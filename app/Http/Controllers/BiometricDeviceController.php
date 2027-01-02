<?php

namespace App\Http\Controllers;

use App\Actions\AttendanceImport;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSyncLog;
use App\Models\BiometricDevice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as Page;

class BiometricDeviceController extends Controller
{
    public function index(Request $request): Page
    {
        $preview = null;
        if ($request->has('preview')) {
            $token = $request->validate(['preview' => ['uuid']])['preview'];
            if ($data = Cache::get($this->key($request, $token))) {
                $batch = Crypt::decrypt($data);
                $preview = ['token' => $token, 'filename' => $batch['filename'], ...$batch['review']];
            }
        }

        return Inertia::render('biometric-devices', [
            'devices' => BiometricDevice::orderBy('device_name')->get(),
            'period' => AcademicYear::where('is_active', true)->first(['name', 'semester', 'start_date', 'end_date']),
            'preview' => $preview,
            'expired' => $request->has('preview') && ! $preview,
            'logs' => AttendanceSyncLog::with(['device:id,device_name', 'triggeredBy:id,name'])
                ->latest('id')->paginate(10, ['id', 'device_id', 'triggered_by', 'source_filename', 'synced_at', 'status', 'total_records', 'success_records', 'failed_records', 'skipped_records']),
        ]);
    }

    public function save(Request $request, ?int $device = null): RedirectResponse
    {
        $model = $device === null ? new BiometricDevice : BiometricDevice::findOrFail($device);
        $data = $request->validate([
            'device_code' => ['required', 'string', 'max:50', Rule::unique('biometric_devices')->ignore($model)],
            'device_name' => ['required', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
            'brand_model' => ['nullable', 'string', 'max:100'],
            'ip_address' => ['nullable', 'ip'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'is_active' => ['required', 'boolean'],
        ], ['device_code.unique' => 'Kode sudah digunakan.', 'required' => 'Wajib diisi.', 'ip' => 'Alamat IP tidak valid.', 'between' => 'Port harus antara 1 dan 65535.']);
        try {
            $model->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['device_code' => 'Kode sudah digunakan.']);
        }

        return to_route('devices.index');
    }

    public function template(): Response
    {
        return response(AttendanceImport::HEADER."\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="presensi.csv"',
        ]);
    }

    private function key(Request $request, string $token): string
    {
        return 'attendance-import:'.$request->user()->id.':'.$token;
    }

    public function preview(Request $request, AttendanceImport $import): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:1024', 'extensions:csv'], 'device_id' => ['nullable', 'integer', 'min:1']],
            ['file.required' => 'Pilih berkas CSV.', 'file.extensions' => 'Gunakan berkas .csv.', 'file.max' => 'Maksimal 1 MB.']);
        $file = $request->file('file');
        $filename = mb_substr($file->getClientOriginalName(), 0, 255);
        $deviceId = $request->integer('device_id') ?: null;
        $records = $import->parse($file);
        $review = $import->review($records, $deviceId);
        $token = (string) Str::uuid();
        Cache::put($this->key($request, $token), Crypt::encrypt(compact('filename', 'deviceId', 'records', 'review')), 900);

        return to_route('devices.index', ['preview' => $token]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $token = $request->validate(['token' => ['required', 'uuid']])['token'];
        Cache::forget($this->key($request, $token));

        return to_route('devices.index');
    }

    public function confirm(Request $request, AttendanceImport $import): RedirectResponse
    {
        $token = $request->validate(['token' => ['required', 'uuid']])['token'];
        $key = $this->key($request, $token);
        $data = Cache::lock($key.':lock', 15)->get(fn () => Cache::pull($key));
        if (! $data) {
            return to_route('devices.index')->withErrors(['token' => 'Pratinjau kedaluwarsa atau sudah diproses.']);
        }
        $batch = Crypt::decrypt($data);
        try {
            $log = DB::transaction(function () use ($import, $batch, $request) {
                $review = $import->review($batch['records'], $batch['deviceId'], true);
                if ($review !== $batch['review']) {
                    throw ValidationException::withMessages(['token' => 'Data berubah. Unggah ulang untuk memeriksa hasil terbaru.']);
                }

                return $import->save($review, $batch['deviceId'], $batch['filename'], $request->user()->id);
            }, 3);
        } catch (ValidationException $e) {
            return to_route('devices.index')->withErrors($e->errors());
        } catch (UniqueConstraintViolationException) {
            return to_route('devices.index')->withErrors(['token' => 'Presensi berubah. Unggah ulang berkas.']);
        }

        return to_route('devices.results', $log);
    }

    public function results(int $log): Page
    {
        $batch = AttendanceSyncLog::with(['device:id,device_name', 'triggeredBy:id,name'])->findOrFail($log);
        $ids = array_filter(array_column($batch->row_results ?? [], 'attendance_id'));
        $records = Attendance::whereIn('id', $ids)->with('student:id,full_name')
            ->orderBy('attendance_date')->get(['id', 'student_id', 'attendance_date', 'check_in_time', 'check_out_time', 'is_verified', 'status', 'sync_log_id']);

        return Inertia::render('import-results', ['log' => $batch, 'records' => $records]);
    }
}

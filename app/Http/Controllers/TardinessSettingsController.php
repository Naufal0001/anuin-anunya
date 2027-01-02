<?php

namespace App\Http\Controllers;

use App\ArrivalRule;
use App\Models\AcademicYear;
use App\Models\TardinessCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TardinessSettingsController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('tardiness-settings', [
            'years' => AcademicYear::orderByDesc('is_active')->orderByDesc('start_date')->get(['id', 'name', 'semester', 'start_date', 'end_date']),
            'schedules' => DB::table('arrival_schedules')->orderByDesc('effective_date')->get(),
            'categories' => TardinessCategory::withExists('tardinessRecords')->orderBy('code')->get(),
        ]);
    }

    public function schedule(Request $request): RedirectResponse
    {
        $request->validate(['academic_year_id' => 'required|integer']);
        DB::transaction(function () use ($request) {
            $year = AcademicYear::lockForUpdate()->findOrFail($request->integer('academic_year_id'));
            $data = $request->validate(['scheduled_time' => 'required|date_format:H:i', 'tolerance' => 'required|integer|min:0|max:1439', 'effective_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$year->start_date->toDateString(), 'before_or_equal:'.$year->end_date->toDateString()]], ['effective_date.*' => 'Pilih tanggal dalam semester.', 'scheduled_time.*' => 'Isi jam masuk yang valid.', 'tolerance.*' => 'Isi toleransi dalam menit mulai dari nol.']);
            if (ArrivalRule::minutes($data['scheduled_time']) + $data['tolerance'] >= 1440) {
                throw ValidationException::withMessages(['tolerance' => 'Batas masuk harus pada hari yang sama.']);
            }
            DB::table('arrival_schedules')->updateOrInsert(['academic_year_id' => $year->id, 'effective_date' => $data['effective_date']], ['scheduled_time' => $data['scheduled_time'].':00', 'tolerance' => $data['tolerance']]);
        }, 3);

        return back();
    }

    public function save(Request $request, ?int $category = null): RedirectResponse
    {
        $duration = $request->input('criteria_type') !== 'frequency';
        $frequency = $request->input('criteria_type') !== 'duration';
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('tardiness_categories')->ignore($category)],
            'name' => 'required|string|max:80', 'criteria_type' => 'required|in:duration,frequency,combined',
            'min_late_minutes' => $duration ? 'required|integer|min:1|max:2147483647' : 'prohibited',
            'max_late_minutes' => $duration ? 'nullable|integer|gte:min_late_minutes|max:2147483647' : 'prohibited',
            'min_frequency_in_period' => $frequency ? 'required|integer|min:1|lte:frequency_period_days' : 'prohibited',
            'frequency_period_days' => $frequency ? 'required|integer|min:1|max:2147483647' : 'prohibited',
            'notify_parent' => 'required|boolean', 'is_active' => 'required|boolean', 'default_action' => 'nullable|string|max:2000',
        ], ['code.unique' => 'Kode sudah terpakai. Gunakan kode lain.', 'min_frequency_in_period.*' => 'Frekuensi harus positif dan tidak melebihi jumlah hari.', 'max_late_minutes.*' => 'Batas atas harus sama atau lebih besar dari minimum.', 'min_late_minutes.*' => 'Isi minimum menit positif.', 'frequency_period_days.*' => 'Isi jumlah hari positif.']);
        DB::transaction(function () use ($data, $category) {
            $rules = TardinessCategory::lockForUpdate()->get();
            $rule = $category ? $rules->find($category) : new TardinessCategory;
            abort_if($rule === null, 404);
            $rule->fill($data + ['max_late_minutes' => null, 'min_late_minutes' => null, 'frequency_period_days' => null, 'min_frequency_in_period' => null, 'default_action' => null]);
            if ($category && array_diff(array_keys($rule->getDirty()), ['is_active']) && $rule->tardinessRecords()->exists()) {
                throw ValidationException::withMessages(['code' => 'Kategori telah digunakan. Nonaktifkan lalu buat versi baru dengan kode berbeda.']);
            }
            foreach ($rules as $other) {
                if ($other->is($rule)) {
                    continue;
                }
                if (mb_strtolower($other->code) === mb_strtolower($rule->code)) {
                    throw ValidationException::withMessages(['code' => 'Kode sudah terpakai.']);
                }
                if ($rule->is_active && $other->is_active && $rule->overlaps($other)) {
                    throw ValidationException::withMessages(['criteria_type' => "Aturan bertumpuk dengan {$other->code}. Sesuaikan rentang atau nonaktifkan salah satunya."]);
                }
            }
            $rule->save();
        }, 3);

        return back();
    }
}

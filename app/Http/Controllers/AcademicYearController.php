<?php

namespace App\Http\Controllers;

use App\Actions\ActivateAcademicYear;
use App\Actions\PlaceStudent;
use App\Models\AcademicYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AcademicYearController extends Controller
{
    public function index(Request $request): Response
    {
        $years = AcademicYear::select(['id', 'name', 'semester', 'start_date', 'end_date', 'is_active'])->orderByDesc('start_date')->get();
        $selected = $years->find($request->integer('year')) ?? $years->firstWhere('is_active', true) ?? $years->first();
        if ($selected) {
            $selected->loadCount(['attendances', 'tardinessRecords', 'violationRecords']);
            $selected->setRelation('classes', $selected->classReadiness());
        }

        return Inertia::render('academic-years', [
            'years' => $years, 'selectedId' => $selected?->id, 'today' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function save(Request $request, ?int $year = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:20', 'semester' => 'required|in:odd,even',
            'start_date' => 'required|date_format:Y-m-d', 'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
        ], [
            'required' => 'Kolom ini wajib diisi.', 'name.max' => 'Nama maksimal 20 karakter.',
            'semester.in' => 'Pilih Ganjil atau Genap.', 'date_format' => 'Tanggal tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
        ]);

        DB::transaction(function () use ($request, $data, $year) {
            $years = AcademicYear::orderBy('id')->lockForUpdate()->get();
            $target = $year === null ? new AcademicYear : $years->findOrFail($year);
            $before = $target->exists ? $target->auditState() : null;
            $others = AcademicYear::query()->when($year !== null, fn ($q) => $q->whereKeyNot($year));
            if ((clone $others)->where('semester', $data['semester'])->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->exists()) {
                throw ValidationException::withMessages(['name' => 'Tahun ajaran dan semester ini sudah terdaftar.']);
            }
            $other = $others->whereDate('start_date', '<=', $data['end_date'])->whereDate('end_date', '>=', $data['start_date'])->first();
            if ($other) {
                $semester = $other->semester === 'odd' ? 'Ganjil' : 'Genap';
                throw ValidationException::withMessages(['start_date' => "Rentang bertumpuk dengan {$other->name} {$semester}."]);
            }
            if ($target->exists) {
                foreach (['attendances' => 'attendance_date', 'tardinessRecords' => 'incident_date', 'violationRecords' => 'incident_datetime'] as $relation => $column) {
                    if ($target->$relation()->where(fn ($q) => $q->whereDate($column, '<', $data['start_date'])->orWhereDate($column, '>', $data['end_date']))->exists()) {
                        throw ValidationException::withMessages(['end_date' => 'Rentang baru tidak mencakup seluruh transaksi yang sudah tercatat.']);
                    }
                }
                $target->alignPlacements($data['start_date'], $data['end_date']);
            } else {
                $target->is_active = false;
            }
            $target->fill($data)->save();
            $target->logChange($before ? 'updated' : 'created', $request->user()->id, $before);
        }, 3);

        return back();
    }

    public function activate(Request $request, int $year, ActivateAcademicYear $activate): RedirectResponse
    {
        $request->validate(['current_id' => 'present|nullable|integer', 'confirm_empty' => 'sometimes|boolean']);
        $activate($year, $request->integer('current_id'), $request->boolean('confirm_empty'), $request->user()->id);

        return back();
    }

    public function place(Request $request, int $year, int $class, PlaceStudent $place): RedirectResponse
    {
        $data = $request->validate(['student_number' => 'required|string|max:30', 'date' => 'required|date_format:Y-m-d']);
        $place($year, $class, $data['student_number'], $data['date']);

        return back();
    }

    public function destroy(Request $request, int $year): RedirectResponse
    {
        DB::transaction(function () use ($request, $year) {
            $target = AcademicYear::lockForUpdate()->findOrFail($year);
            if ($target->is_active || $target->classes()->exists() || $target->attendances()->exists() || $target->tardinessRecords()->exists() || $target->violationRecords()->exists()) {
                throw ValidationException::withMessages(['year' => 'Semester aktif atau yang sudah digunakan tidak dapat dihapus.']);
            }
            $before = $target->auditState();
            $target->delete();
            $target->logChange('deleted', $request->user()->id, $before);
        }, 3);

        return back();
    }

    public function addClass(Request $request, int $year): RedirectResponse
    {
        $request->merge(['name' => $request->string('name')->squish()->toString()]);
        $data = $request->validate(['name' => 'required|string|max:30', 'grade_level' => 'required|integer|between:7,9'],
            ['name.required' => 'Isi nama kelas.', 'name.max' => 'Nama maksimal 30 karakter.', 'grade_level.between' => 'Pilih tingkat 7–9.']);
        DB::transaction(function () use ($year, $data) {
            $target = AcademicYear::lockForUpdate()->findOrFail($year);
            if ($target->classes()->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->exists()) {
                throw ValidationException::withMessages(['name' => 'Nama kelas sudah digunakan pada semester ini.']);
            }
            $target->classes()->create($data);
        });

        return back();
    }
}

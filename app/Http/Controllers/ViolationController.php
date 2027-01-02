<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\ViolationCategory;
use App\Models\ViolationRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ViolationController extends Controller
{
    private function allowed(SchoolClass $room, string $action): bool
    {
        return Gate::allows('class-action', [$room->id, $action]);
    }

    /** @return Builder<ViolationRecord> */
    private function cases(SchoolClass $room): Builder
    {
        abort_unless($this->allowed($room, 'violation') || $this->allowed($room, 'guidance'), 403);

        return ViolationRecord::where('academic_year_id', $room->academic_year_id)
            ->whereExists(fn ($q) => $q->from('student_placements as p')->whereColumn('p.student_id', 'violation_records.student_id')->where('p.class_id', $room->id)->whereRaw('violation_records.incident_date BETWEEN p.start_date AND p.end_date'))
            ->with(['student:id,full_name,student_number,status', 'violationCategory:id,name,code,severity_level,notify_parent']);
    }

    public function index(Request $request, SchoolClass $schoolClass): Response
    {
        $cases = $this->cases($schoolClass);
        $canRecord = $this->allowed($schoolClass, 'violation');
        $today = now('Asia/Jakarta');
        $start = $schoolClass->academicYear->start_date->toDateString();
        $end = $today->toDateString();
        $request->validate(['date' => "sometimes|date_format:Y-m-d|after_or_equal:$start|before_or_equal:$end"]);
        $date = $request->input('date', $end);

        return Inertia::render('violations', [
            'room' => $schoolClass->only('id', 'name'),
            'date' => $date,
            'start' => $start,
            'end' => $end,
            'time' => $today->format('H:i'),
            'selected' => $request->integer('student'), 'canRecord' => $canRecord, 'submission' => Str::uuid()->toString(),
            'students' => $canRecord ? $schoolClass->placedStudents()->wherePivot('start_date', '<=', $date)->wherePivot('end_date', '>=', $date)->where('status', 'active')->orderBy('full_name')->get(['students.id', 'full_name', 'student_number'])->makeHidden('pivot') : [],
            'categories' => $canRecord ? ViolationCategory::where('archived', false)->where('is_active', true)->orderBy('name')->get() : [],
            'cases' => $cases->orderByDesc('incident_datetime')->orderByDesc('id')->get(['id', 'student_id', 'violation_category_id', 'incident_datetime', 'status']),
        ]);
    }

    public function store(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        Gate::authorize('class-action', [$schoolClass->id, 'violation']);
        $data = $request->validate([
            'student_id' => 'required|integer',
            'submission_id' => 'required|uuid',
            'category_group' => 'required|in:uniform,discipline,other',
            'violation_category_id' => 'required|integer',
            'revision' => 'required|integer',
            'incident_datetime' => 'required|date_format:Y-m-d\\TH:i',
            'description' => 'required|string|max:5000|regex:/[\\pL\\pN]/u',
            'location' => 'nullable|string|max:100',
            'follow_up_action' => 'nullable|string|max:2000',
            'approved_parent_summary' => 'nullable|string|max:1000',
        ], ['description.*' => 'Isi kronologi dengan teks hingga 5.000 karakter.', 'location.*' => 'Lokasi maksimal 100 karakter.']);
        $actor = $request->user()->id;
        $incident = CarbonImmutable::parse($data['incident_datetime'], 'Asia/Jakarta');
        $date = $incident->toDateString();
        [$id,$result] = DB::transaction(function () use ($schoolClass, $data, $actor, $incident, $date) {
            $year = AcademicYear::lockForUpdate()->findOrFail($schoolClass->academic_year_id);
            Gate::authorize('class-action', [$schoolClass->id, 'violation']);
            if ($incident->isFuture() || $date < $year->start_date->toDateString() || $date > $year->end_date->toDateString()) {
                throw ValidationException::withMessages([
                    'incident_datetime' => 'Pilih waktu dalam semester aktif yang tidak melewati waktu sekarang (WIB).',
                ]);
            }
            $student = $schoolClass->placedStudents()->wherePivot('start_date', '<=', $date)->wherePivot('end_date', '>=', $date)->where('status', 'active')->lockForUpdate()->find((int) $data['student_id']);
            if (! $student) {
                throw ValidationException::withMessages([
                    'student_id' => 'Siswa harus aktif dan berada di kelas ini pada tanggal kejadian.',
                ]);
            }
            $existing = ViolationRecord::where('submission_id', $data['submission_id'])->lockForUpdate()->first();
            if ($existing) {
                if ($existing->recorded_by != $actor || $existing->student_id != $student->id || ! $existing->incident_datetime->equalTo($incident)) {
                    throw ValidationException::withMessages(['submission_id' => 'Formulir sudah digunakan. Buka formulir baru.']);
                }

                return [$existing->id, 'Kasus sudah tersimpan. Tidak ada pesan tambahan.'];
            }
            $category = ViolationCategory::where('category_group', $data['category_group'])->where('revision', $data['revision'])->where('archived', false)->where('is_active', true)->lockForUpdate()->find((int) $data['violation_category_id']);
            if (! $category) {
                throw ValidationException::withMessages([
                    'violation_category_id' => 'Kategori berubah atau tidak aktif. Periksa dan pilih ulang jenis pelanggaran.',
                ]);
            }
            unset($data['category_group'],$data['revision']);
            $data['incident_datetime'] = $incident->utc();
            $record = ViolationRecord::create($data + [
                'academic_year_id' => $year->id,
                'recorded_by' => $actor,
                'status' => 'recorded',
            ]);
            if (! $category->notify_parent) {
                return [$record->id, 'Kasus tersimpan. Pemberitahuan wali tidak diaktifkan.'];
            }

            $parent = $student->primaryContact();
            if (! $parent) {
                return [$record->id, 'Kasus tersimpan. Pesan belum terkirim. Minta admin memeriksa wali utama aktif.'];
            }
            $record->parentNotifications()->create([
                'student_id' => $student->id,
                'parent_user_id' => $parent->id,
                'created_by' => $actor,
                'notification_type' => 'violation',
                'channel' => 'in_app',
                'title' => 'Pemberitahuan pelanggaran',
                'message' => $student->full_name.' · '.$category->name.' · '.$incident->format('d-m-Y H:i').' WIB. '.($record->approved_parent_summary ?? ''),
                'delivery_status' => 'sent',
                'sent_at' => now(),
            ]);

            return [$record->id, 'Kasus tersimpan. Pemberitahuan terkirim ke portal wali.'];
        }, 3);

        return to_route('violations.show', [$schoolClass, $id])->with('result', $result);
    }

    public function show(SchoolClass $schoolClass, int $violation): Response
    {
        $record = $this->cases($schoolClass)->with('recordedBy:id,name')->findOrFail($violation);

        return Inertia::render('violation-detail', [
            'room' => $schoolClass->only('id', 'name'),
            'record' => $record->makeHidden(['submission_id', 'evidence_url']),
            'result' => session('result'),
            'canGuide' => $this->allowed($schoolClass, 'guidance') && $record->student->status === 'active',
            'actions' => DB::table('violation_actions as a')->join('users as u', 'u.id', '=', 'a.actor_id')->where('violation_record_id', $record->id)->orderBy('a.id')->get(['u.name', 'a.from_status', 'a.to_status', 'a.action', 'a.created_at']),
        ]);
    }

    public function update(Request $request, SchoolClass $schoolClass, int $violation): RedirectResponse
    {
        Gate::authorize('class-action', [$schoolClass->id, 'guidance']);
        $data = $request->validate([
            'status' => 'required|in:under_guidance,resolved',
            'action' => 'required|string|max:2000|regex:/[\\pL\\pN]/u'], [
                'action.*' => 'Isi rencana atau hasil pembinaan hingga 2.000 karakter.',
            ]);
        DB::transaction(function () use ($request, $schoolClass, $violation, $data) {
            AcademicYear::lockForUpdate()->findOrFail($schoolClass->academic_year_id);
            Gate::authorize('class-action', [$schoolClass->id, 'guidance']);
            $record = $this->cases($schoolClass)->lockForUpdate()->findOrFail($violation);
            $next = ['recorded' => 'under_guidance', 'under_guidance' => 'resolved'];
            if (($next[$record->status] ?? null) !== $data['status'] || ! $record->student()->where('status', 'active')->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['status' => 'Perubahan tidak diizinkan. Periksa status kasus dan siswa.']);
            }
            DB::table('violation_actions')->insert([
                'violation_record_id' => $record->id,
                'actor_id' => $request->user()->id,
                'from_status' => $record->status,
                'to_status' => $data['status'],
                'action' => $data['action'],
                'created_at' => now(),
            ]);
            $record->update(['status' => $data['status']]);
        }, 3);

        return to_route('violations.show', [$schoolClass, $violation])->with('result', 'Pembinaan tersimpan.');
    }
}

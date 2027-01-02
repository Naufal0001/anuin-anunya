<?php

namespace App\Http\Controllers;

use App\Actions\ClassifyTardiness;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\TardinessRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TardinessController extends Controller
{
    private function eligible(SchoolClass $room, int $id, bool $lock = false): Attendance
    {
        Gate::authorize('class-action', [$room->id, 'tardiness']);

        return Attendance::where('academic_year_id', $room->academic_year_id)->where('status', 'late')->where('is_verified', true)
            ->whereDate('attendance_date', '<=', now('Asia/Jakarta')->toDateString())
            ->whereExists(fn ($q) => $q->from('student_placements as p')->whereColumn('p.student_id', 'attendances.student_id')->where('p.class_id', $room->id)->whereRaw('DATE(attendances.attendance_date) BETWEEN p.start_date AND p.end_date'))
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function show(SchoolClass $schoolClass, int $attendance, ClassifyTardiness $classifier): Response|RedirectResponse
    {
        $a = $this->eligible($schoolClass, $attendance);
        if ($a->tardinessRecord()->exists()) {
            return to_route('classes.pending-tardiness', $schoolClass)->with('tardiness_result', 'Catatan sudah ada. Tidak ada pesan tambahan.');
        }
        $year = $a->academicYear;

        return Inertia::render('tardiness', ['room' => $schoolClass->only('id', 'name'), 'period' => $year->name.' · '.($year->semester === 'odd' ? 'Ganjil' : 'Genap'), 'student' => $a->student->only('full_name', 'student_number'), 'id' => $a->id, 'preview' => $classifier->preview($a)]);
    }

    public function store(Request $request, SchoolClass $schoolClass, int $attendance, ClassifyTardiness $classifier): RedirectResponse
    {
        Gate::authorize('class-action', [$schoolClass->id, 'tardiness']);
        $data = $request->validate(['reason' => 'required|string|max:2000', 'follow_up_action' => 'nullable|string|max:2000', 'version' => 'required|string'], ['reason.*' => 'Isi alasan maksimal 2.000 karakter.', 'follow_up_action.*' => 'Tindakan maksimal 2.000 karakter.']);
        $result = DB::transaction(function () use ($request, $schoolClass, $attendance, $classifier, $data) {
            AcademicYear::lockForUpdate()->findOrFail($schoolClass->academic_year_id);
            $a = $this->eligible($schoolClass, $attendance, true);
            if ($a->tardinessRecord()->exists()) {
                return 'Catatan sudah ada. Tidak ada pesan tambahan.';
            }
            $p = $classifier->preview($a, true);
            if (isset($p['error']) || $p['version'] !== $data['version']) {
                throw ValidationException::withMessages(['version' => $p['error'] ?? 'Perhitungan berubah. Tinjau kembali sebelum menyimpan.']);
            }
            $actor = $request->user()->id;
            $record = $a->tardinessRecord()->create(['student_id' => $a->student_id, 'academic_year_id' => $a->academic_year_id, 'recorded_by' => $actor, 'incident_date' => $p['date'], 'scheduled_time' => $p['schedule']['time'].':00', 'arrival_time' => $p['arrival'].':00', 'late_duration_minutes' => $p['minutes'], 'frequency_counts' => $p['counts'], 'tardiness_category_id' => $p['category']['id'], 'reason' => $data['reason'], 'follow_up_action' => $data['follow_up_action'] ?? null]);
            $status = $p['category']['notify_parent'] ? $this->notify($record, $actor) : 'Tidak diwajibkan oleh kategori.';

            return "Catatan {$p['category']['code']} tersimpan.\nPemberitahuan wali · ".$status;
        }, 3);

        return to_route('classes.pending-tardiness', $schoolClass)->with('tardiness_result', $result);
    }

    private function notify(TardinessRecord $record, int $actor): string
    {
        $student = $record->student()->lockForUpdate()->firstOrFail();
        $parent = $student->primaryContact();
        if (! $parent) {
            return 'Belum dikirim. Minta admin memeriksa wali utama aktif.';
        }
        $record->parentNotifications()->create(['student_id' => $student->id, 'parent_user_id' => $parent->id, 'created_by' => $actor, 'notification_type' => 'tardiness', 'channel' => 'in_app', 'title' => 'Pemberitahuan keterlambatan', 'message' => $student->full_name.' datang terlambat '.$record->late_duration_minutes.' menit pada '.$record->incident_date->format('d-m-Y').'.', 'delivery_status' => 'sent', 'sent_at' => now()]);

        return 'Terkirim ke portal wali.';
    }
}

<?php

namespace App\Http\Controllers;

use App\ArrivalRule;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\SchoolAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    private const ACTIONS = ['attendance.create', 'attendance.edit', 'attendance.verify'];

    public function queue(Request $request, SchoolClass $schoolClass): Response
    {
        $pending = $request->routeIs('classes.pending-tardiness');
        Gate::authorize('class-action', [$schoolClass->id, $pending ? 'tardiness' : 'attendance.verify']);

        $request->validate(['q' => 'nullable|string|max:100']);
        $search = $request->input('q');
        $drafts = DB::table('attendances as a')
            ->join('students as s', 's.id', 'a.student_id')
            ->join('student_placements as p', 'p.student_id', 'a.student_id')
            ->where('p.class_id', $schoolClass->id)
            ->where('a.academic_year_id', $schoolClass->academic_year_id)
            ->whereRaw('DATE(a.attendance_date) BETWEEN p.start_date AND p.end_date')
            ->where('a.is_verified', $pending)
            ->whereDate('a.attendance_date', '<=', now('Asia/Jakarta')->toDateString())
            ->when($pending, fn ($q) => $q->where('a.status', 'late')->whereNotExists(fn ($t) => $t->from('tardiness_records')->whereColumn('attendance_id', 'a.id')))
            ->when($pending && filled($search), fn ($q) => $q->where(fn ($q) => $q->where('s.full_name', 'like', "%$search%")->orWhere('s.student_number', 'like', "%$search%")))
            ->orderBy('a.attendance_date')->orderBy('s.full_name')->orderBy('a.id')
            ->paginate(30, ['a.id', 's.full_name', 's.student_number', 'a.attendance_date', 'a.check_in_time', 'a.check_out_time', 'a.status'])->withQueryString();

        return Inertia::render('attendance-queue', ['search' => $search, 'canInput' => $request->user()->can('class-action', [$schoolClass->id, 'attendance.create']), 'result' => $request->session()->get('tardiness_result'), 'pending' => $pending, 'room' => $schoolClass->name, 'roomId' => $schoolClass->id, 'drafts' => $drafts]);
    }

    public function index(Request $request, SchoolClass $schoolClass): Response
    {
        $permissions = SchoolAccess::scope($request->user())->whereIn('p.action', self::ACTIONS)
            ->orderBy('c.name')->get(['p.class_id', 'c.name', 'p.action']);
        $actions = $permissions->where('class_id', $schoolClass->id)->pluck('action');
        abort_if($actions->isEmpty(), 403);
        $year = $schoolClass->academicYear;
        $date = $this->date($request, $year);
        $students = $schoolClass->placedStudents()->wherePivot('start_date', '<=', $date)->wherePivot('end_date', '>=', $date)
            ->when($date === now('Asia/Jakarta')->toDateString(), fn ($q) => $q->where('status', 'active'))
            ->orderBy('full_name')->get(['students.id', 'full_name', 'student_number', 'status']);
        $records = Attendance::whereIn('student_id', $students->modelKeys())->whereDate('attendance_date', $date)
            ->where('academic_year_id', $year->id)->withExists('tardinessRecord')->get()->keyBy('student_id');

        $schedule = ArrivalRule::schedule($year->id, $date);

        return Inertia::render('attendance', [
            'room' => $schoolClass->id, 'rooms' => $permissions->unique('class_id')->values()->map(fn ($p) => ['id' => $p->class_id, 'name' => $p->name]),
            'actions' => $actions, 'recap' => $request->user()->can('class-action', [$schoolClass->id, 'reports']),
            'period' => $year->name.' · '.($year->semester === 'odd' ? 'Ganjil' : 'Genap'),
            'start' => $year->start_date->toDateString(), 'end' => $year->referenceDate(), 'date' => $date,
            'cutoff' => $schedule['cutoff'] ?? null,
            'rows' => $students->map(function ($student) use ($records, $schedule) {
                $a = $records->get($student->id);

                return ['student' => $student->id, 'name' => $student->full_name, 'nis' => $student->student_number, 'active' => $student->status === 'active',
                    'id' => $a?->id, 'version' => $a ? $this->version($a, $schedule) : null, 'verified' => (bool) $a?->is_verified,
                    'pending' => $a?->is_verified && $a->status === 'late' && ! $a->getAttribute('tardiness_record_exists'),
                    'source' => $a?->source, ...$this->fields($a)];
            }),
        ]);
    }

    private function date(Request $request, AcademicYear $year, bool $required = false): string
    {
        $request->validate(['date' => [$required ? 'required' : 'sometimes', 'date_format:Y-m-d', 'after_or_equal:'.$year->start_date->toDateString(), 'before_or_equal:'.$year->referenceDate()]],
            ['date.*' => 'Pilih tanggal dalam semester aktif hingga hari ini.']);

        return $request->input('date', $year->referenceDate());
    }

    /** @return array<string,?string> */
    private function fields(?Attendance $a): array
    {
        return ['arrival' => $a?->check_in_time ? substr($a->check_in_time, 0, 5) : null,
            'departure' => $a?->check_out_time ? substr($a->check_out_time, 0, 5) : null,
            'status' => $a?->status, 'notes' => $a?->notes];
    }

    /** @param array{time:string,cutoff:string}|null $schedule */
    private function version(Attendance $a, ?array $schedule): string
    {
        return hash('sha256', json_encode([$a->getRawOriginal('revision'), $a->id, $a->student_id, $a->source, $a->check_in_time, $a->check_out_time, $a->status, $a->notes, $schedule], JSON_THROW_ON_ERROR));
    }

    /** @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function validateFields(array $data, ?string $cutoff): array
    {
        $away = in_array($data['status'] ?? null, ['excused', 'sick', 'absent'], true);
        $values = Validator::make($data, [
            'status' => 'required|in:present,late,excused,sick,absent',
            'arrival' => [$away ? 'prohibited' : 'required', 'nullable', 'date_format:H:i'],
            'departure' => ['nullable', ...($away ? ['prohibited'] : ['date_format:H:i', 'after_or_equal:arrival'])],
            'notes' => [$away ? 'required' : 'nullable', 'string', 'max:2000'],
        ], ['status.*' => 'Pilih status yang sesuai.', 'arrival.*' => 'Isi jam masuk yang valid untuk kehadiran saja.',
            'departure.*' => 'Jam pulang hanya untuk kehadiran dan tidak boleh sebelum masuk.', 'notes.*' => 'Isi keterangan maksimal 2.000 karakter.'])->validate();
        if (! $away && ! $cutoff) {
            throw ValidationException::withMessages(['arrival' => 'Jadwal belum tersedia. Hubungi admin untuk mengatur jam masuk.']);
        }
        if (! $away && ArrivalRule::status($values['arrival'], $cutoff) !== $values['status']) {
            throw ValidationException::withMessages(['status' => 'Status tidak sesuai dengan batas masuk. Muat ulang dan periksa jam masuk.']);
        }

        return $values;
    }

    public function store(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        return $this->save($request, $schoolClass, null);
    }

    public function update(Request $request, SchoolClass $schoolClass, int $attendance): RedirectResponse
    {
        return $this->save($request, $schoolClass, $attendance);
    }

    private function save(Request $request, SchoolClass $room, ?int $id): RedirectResponse
    {
        $action = $id === null ? 'attendance.create' : 'attendance.edit';
        Gate::authorize('class-action', [$room->id, $action]);
        $request->validate(['student' => 'required|integer|min:1', 'version' => $id ? 'required|string' : 'nullable',
            'reason' => $id ? 'required|string|max:1000' : 'nullable', ], ['reason.*' => 'Isi alasan koreksi maksimal 1.000 karakter.']);

        $student = $request->integer('student');
        DB::transaction(function () use ($request, $room, $id, $action, $student) {
            $date = $this->lockContext($request, $room, $action, [$student]);
            $schedule = ArrivalRule::schedule($room->academic_year_id, $date);
            $values = $this->validateFields($request->all(), $schedule['cutoff'] ?? null);
            $a = Attendance::where('student_id', $student)->whereDate('attendance_date', $date)->lockForUpdate()->first();
            if ($id === null) {
                if ($a) {
                    $this->conflict();
                }
                $a = new Attendance(['student_id' => $student, 'academic_year_id' => $room->academic_year_id, 'attendance_date' => $date, 'source' => 'manual_input']);
            } else {
                if (! $a || $a->id !== $id || $a->academic_year_id !== $room->academic_year_id || $a->is_verified || $this->version($a, $schedule) !== $request->input('version')) {
                    $this->conflict();
                }
                if (($a->check_in_time || $a->check_out_time) && empty($values['arrival'])) {
                    $request->validate(['clear_times' => 'accepted'], ['clear_times.*' => 'Konfirmasikan pengosongan jam masuk dan pulang.']);
                }
            }
            $a->fill(['check_in_time' => empty($values['arrival']) ? null : $values['arrival'].':00',
                'check_out_time' => empty($values['departure']) ? null : $values['departure'].':00',
                'status' => $values['status'], 'notes' => $values['notes'] ?? null]);
            $this->persist($a, $request->user()->id, $id ? 'correct' : 'create', $id ? $request->input('reason') : null);
        }, 3);

        return back();
    }

    public function verify(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        Gate::authorize('class-action', [$schoolClass->id, 'attendance.verify']);
        $items = $request->validate(['items' => 'required|array|min:1', 'items.*.id' => 'required|integer|distinct', 'items.*.student' => 'required|integer|distinct', 'items.*.version' => 'required|string'])['items'];
        DB::transaction(function () use ($request, $schoolClass, $items) {
            $date = $this->lockContext($request, $schoolClass, 'attendance.verify', array_column($items, 'student'));
            $schedule = ArrivalRule::schedule($schoolClass->academic_year_id, $date);
            $rows = Attendance::whereIn('id', array_column($items, 'id'))->whereDate('attendance_date', $date)
                ->where('academic_year_id', $schoolClass->academic_year_id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($items as $item) {
                $a = $rows->get((int) $item['id']);
                if (! $a || $a->is_verified || $a->student_id !== (int) $item['student'] || $this->version($a, $schedule) !== $item['version']) {
                    $this->conflict();
                }
                try {
                    $this->validateFields($this->fields($a), $schedule['cutoff'] ?? null);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['items' => "Periksa draf #{$a->id}. ".$e->getMessage()]);
                }
            }
            $time = now();
            foreach ($rows as $a) {
                $a->fill(['is_verified' => true, 'verified_by' => $request->user()->id, 'verified_at' => $time]);
                if ($a->check_in_time) {
                    $a->scheduled_time = $schedule['time'].':00';
                    $a->arrival_cutoff = $schedule['cutoff'].':00';
                }
                $this->persist($a, $request->user()->id, 'verify');
            }
        }, 3);

        return back();
    }

    /** @param list<int> $students */
    private function lockContext(Request $request, SchoolClass $room, string $action, array $students): string
    {
        $year = AcademicYear::lockForUpdate()->findOrFail($room->academic_year_id);
        Gate::authorize('class-action', [$room->id, $action]);
        $date = $this->date($request, $year, true);
        $placed = $room->placedStudents()->whereIn('students.id', $students)->where('status', 'active')
            ->wherePivot('start_date', '<=', $date)->wherePivot('end_date', '>=', $date)->lockForUpdate()->get(['students.id']);
        if ($placed->count() !== count($students)) {
            $this->conflict();
        }

        return $date;
    }

    private function conflict(): never
    {
        throw ValidationException::withMessages(['conflict' => 'Data presensi atau penempatan sudah berubah. Muat ulang daftar sebelum melanjutkan.']);
    }

    private function persist(Attendance $a, int $actor, string $event, ?string $reason = null): void
    {
        $before = $a->exists ? json_encode($a->getRawOriginal(), JSON_THROW_ON_ERROR) : null;
        $a->revision = (int) $a->revision + 1;
        $a->save();
        DB::table('attendance_changes')->insert(['attendance_id' => $a->id, 'actor_id' => $actor, 'event' => $event, 'reason' => $reason, 'before_state' => $before, 'after_state' => json_encode($a->getAttributes(), JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}

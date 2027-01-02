<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\ReportExport;
use App\SchoolAccess;
use App\StudentReport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Download;

class ReportController extends Controller
{
    public function __invoke(Request $request, ?string $format = null): Response|Download
    {
        Gate::authorize('school-dashboard');
        $user = $request->user();
        $admin = SchoolAccess::role($user) === 'admin';
        $tasks = SchoolAccess::scope($user)->whereIn('p.action', ['reports', 'history'])->get(['p.action', 'p.class_id', 'c.academic_year_id']);
        $canReport = $admin || $tasks->contains('action', 'reports');
        $canHistory = $admin || $tasks->contains('action', 'history');
        $request->validate([
            'type' => 'sometimes|in:combined,attendance,tardiness,violations,history',
            'year' => 'sometimes|integer', 'room' => 'nullable|integer', 'student' => 'nullable|integer',
            'detail' => 'sometimes|integer|min:1', 'page' => 'sometimes|integer|between:1,1000000', 'event_page' => 'sometimes|integer|between:1,1000000',
        ]);
        $type = $request->input('type', $canReport ? 'combined' : 'history');
        $history = $type === 'history';
        abort_unless($history ? $canHistory : $canReport, 403);
        $allowed = $tasks->where('action', $history ? 'history' : 'reports');
        $years = AcademicYear::query()->when(! $admin, fn ($q) => $q->whereIn('id', $allowed->pluck('academic_year_id')))
            ->orderByDesc('is_active')->orderByDesc('start_date')->get();
        $year = $request->has('year') ? $years->find($request->integer('year')) : $years->first();
        abort_if(! $year && $request->hasAny(['year', 'room', 'student', 'detail']), 403);
        $rooms = $year?->classes()->when(! $admin, fn ($q) => $q->whereIn('id', $allowed->pluck('class_id')))
            ->orderBy('name')->get(['id', 'name']) ?? collect();
        $room = $request->filled('room') ? $request->integer('room') : null;
        abort_if($room !== null && ! $rooms->contains('id', $room), 403);
        $classes = $room ? [$room] : array_values(array_map(intval(...), $rooms->pluck('id')->all()));
        $historyClasses = $admin ? $classes : array_values(array_intersect($classes, $tasks->where('action', 'history')->pluck('class_id')->all()));

        $start = $year?->start_date->toDateString();
        $end = $year?->end_date->toDateString();
        $date = ['bail', 'nullable', 'date_format:Y-m-d', "after_or_equal:$start", "before_or_equal:$end"];
        $request->validate(['from' => $date, 'to' => $date], [
            'from.*' => 'Tanggal awal harus berada dalam semester yang dipilih.',
            'to.*' => 'Tanggal akhir harus berada dalam semester yang dipilih.',
        ]);
        $from = $request->input('from') ?? $start;
        $to = $request->input('to') ?? $end;
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'Tanggal akhir tidak boleh sebelum tanggal awal.']);
        }
        $placements = DB::table('student_placements as p')->join('students as s', 's.id', 'p.student_id')
            ->whereIn('p.class_id', $classes)->where('p.start_date', '<=', $to ?? '9999-12-31')->where('p.end_date', '>=', $from ?? '1000-01-01')
            ->orderBy('s.full_name')->orderBy('s.id')->orderBy('p.start_date')
            ->get(['s.id', 's.full_name', 's.student_number', 'p.class_id']);
        $students = $placements->groupBy('id')->map(function ($items) use ($historyClasses, $rooms) {
            $first = $items->first();
            $ids = $items->pluck('class_id')->unique();

            return ['id' => $first->id, 'name' => $first->full_name, 'number' => $first->student_number,
                'classes' => $ids->map(fn ($id) => $rooms->firstWhere('id', $id)->name)->implode(', '),
                'history' => $ids->intersect($historyClasses)->isNotEmpty()];
        });
        $student = $request->filled('student') ? $request->integer('student') : null;
        abort_if($student !== null && ! $students->has($student), 403);
        $selected = $student ? $students->only([$student]) : $students;
        $detail = $request->integer('detail');
        abort_if($detail && ! ($selected->get($detail)['history'] ?? false), 403);
        $summary = $timeline = null;
        $exports = [];
        abort_if($format && ($history || $detail || ! $year || $selected->isEmpty()), 403);
        $rows = $selected->values();
        if ($year && $from && $to) {
            if ($detail) {
                $events = (new StudentReport($year->id, $historyClasses, $from, $to, $detail))->timeline();
                $timeline = $this->paginate($events, 'event_page');
            } elseif (! $history) {
                $scope = hash('sha256', $user->id.'|'.implode(',', $classes));
                abort_if($format && $request->input('scope') !== $scope, 403);
                $summary = (new StudentReport($year->id, $classes, $from, $to, $student))->summary($type, array_values(array_map(intval(...), $selected->keys()->all())));
                $rows = $rows->map(fn ($row) => $row + ['counts' => $summary['rows'][$row['id']]]);
                unset($summary['rows']);
                if ($format) {
                    $caption = $room ? $rooms->firstWhere('id', $room)->name : ($admin ? 'Seluruh sekolah' : $rooms->pluck('name')->implode(', '));
                    if ($student) {
                        $caption .= ' · '.$selected->first()['name'].' ('.$selected->first()['number'].')';
                    }

                    return ReportExport::download($format, [
                        config('app.school_name'), 'Laporan '.StudentReport::TYPES[$type],
                        $year->name.' '.($year->semester === 'odd' ? 'Ganjil' : 'Genap')." · $from — $to",
                        $caption.' · '.$rows->count().' siswa', 'Dibuat '.now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                        'Presensi dalam hari-siswa · Durasi dalam menit · Pelanggaran dalam kasus',
                    ], $summary, $rows->all());
                }
                if ($rows->isNotEmpty()) {
                    foreach (['pdf', 'xlsx'] as $extension) {
                        $exports[$extension] = URL::signedRoute('reports.export', [
                            'format' => $extension, 'year' => $year->id, ...compact('scope', 'type', 'room', 'student', 'from', 'to'),
                        ]);
                    }
                }
            }
        }

        return Inertia::render('reports', [
            'exports' => $exports, 'labels' => StudentReport::LABELS, 'types' => StudentReport::TYPES,
            'years' => $years->map(fn ($y) => ['id' => $y->id, 'name' => $y->name.' · '.($y->semester === 'odd' ? 'Ganjil' : 'Genap')]),
            'rooms' => $rooms, 'students' => $students->values()->map(fn ($s) => array_intersect_key($s, array_flip(['id', 'name', 'number']))),
            'filters' => ['year' => $year?->id, 'type' => $type, 'room' => $room, 'student' => $student, 'from' => $from, 'to' => $to, 'page' => $request->integer('page', 1)],
            'canReport' => $canReport, 'canHistory' => $canHistory, 'admin' => $admin,
            'summary' => $summary, 'rows' => $detail ? null : $this->paginate($rows->all(), 'page'),
            'detail' => $students->get($detail), 'timeline' => $timeline,
        ]);
    }

    /**
     * @param  array<int,mixed>  $items
     * @return LengthAwarePaginator<int,mixed>
     */
    private function paginate(array $items, string $key): LengthAwarePaginator
    {
        $page = request()->integer($key, 1);

        return (new LengthAwarePaginator(array_slice($items, ($page - 1) * 25, 25), count($items), 25, $page, [
            'path' => request()->url(), 'pageName' => $key,
        ]))->withQueryString();
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\SchoolAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceRecapController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $admin = SchoolAccess::role($user) === 'admin';
        $assigned = SchoolAccess::scope($user)->where('p.action', 'reports')->select('p.class_id');
        $classes = SchoolClass::query()->when(! $admin, fn ($q) => $q->whereIn('id', $assigned));
        $years = AcademicYear::whereIn('id', (clone $classes)->select('academic_year_id'))->orderByDesc('is_active')->orderByDesc('start_date')->get();
        abort_if(! $admin && $years->isEmpty(), 403);
        $request->validate(['year' => 'sometimes|integer', 'room' => 'nullable|integer']);
        $year = $request->has('year') ? $years->find($request->integer('year')) : $years->first();
        abort_if(! $year && $request->has('year'), 403);
        $rooms = $classes->where('academic_year_id', $year?->id)->orderBy('name')->get(['id', 'name']);
        $room = $request->integer('room');
        abort_if($request->filled('room') && ! $rooms->find($room), 403);
        $start = $year?->start_date->toDateString();
        $end = $year?->end_date->toDateString();
        $request->validate(['from' => ['sometimes', 'date_format:Y-m-d', "after_or_equal:$start", "before_or_equal:$end"],
            'to' => ['sometimes', 'date_format:Y-m-d', "after_or_equal:$start", "before_or_equal:$end", ...($request->has('from') ? ['after_or_equal:from'] : [])]],
            ['from.*' => 'Periksa tanggal awal semester.', 'to.*' => 'Periksa tanggal akhir dan urutan rentang.']);
        $from = $request->input('from', $start);
        $to = $request->input('to', $end);
        $records = DB::table('attendances as a')->join('student_placements as p', 'p.student_id', 'a.student_id')
            ->whereIn('p.class_id', $room ? [$room] : $rooms->modelKeys())->where('a.academic_year_id', $year?->id)
            ->where('a.is_verified', true)->whereDate('a.attendance_date', '>=', $from ?? '1900-01-01')->whereDate('a.attendance_date', '<=', $to ?? '1900-01-01')
            ->whereRaw('DATE(a.attendance_date) BETWEEN p.start_date AND p.end_date')
            ->groupBy('p.class_id', 'a.status')->selectRaw('p.class_id, a.status, COUNT(*) as total')->get()->groupBy('class_id');

        return Inertia::render('attendance-recap', [
            'years' => $years->map(fn ($y) => ['id' => $y->id, 'name' => $y->name.' · '.($y->semester === 'odd' ? 'Ganjil' : 'Genap')]),
            'year' => $year?->id, 'rooms' => $rooms, 'room' => $room, 'start' => $start, 'end' => $end, 'from' => $from, 'to' => $to,
            'rows' => $rooms->filter(fn ($r) => ! $room || $r->id === $room)->values()->map(fn ($r) => ['name' => $r->name, 'totals' => $records->get($r->id, collect())->pluck('total', 'status')]),
        ]);
    }
}

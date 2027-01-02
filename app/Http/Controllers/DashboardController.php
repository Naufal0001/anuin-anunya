<?php

namespace App\Http\Controllers;

use App\DashboardSummary;
use App\Models\AcademicYear;
use App\SchoolAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->can('family-portal')) {
            return to_route('portal');
        }
        if ($request->boolean('verified') && ! $user->can('school-dashboard')) {
            return to_route('unassigned');
        }
        Gate::authorize('school-dashboard');

        $admin = SchoolAccess::role($user) === 'admin';
        $tasks = $admin ? collect() : SchoolAccess::scope($user)->orderBy('c.name')->get(['p.class_id', 'c.name', 'c.academic_year_id', 'p.action']);
        $years = AcademicYear::query()->when(! $admin, fn ($q) => $q->whereIn('id', $tasks->pluck('academic_year_id')))
            ->orderByDesc('is_active')->orderByDesc('start_date')->get();
        $request->validate(['year' => 'sometimes|integer', 'room' => 'nullable|integer', 'metric' => 'sometimes|string']);
        $year = $request->has('year') ? $years->find($request->integer('year')) : $years->first();
        abort_if(! $year && $request->has('year'), 403);
        $rooms = $year?->classes()->when(! $admin, fn ($q) => $q->whereIn('id', $tasks->pluck('class_id')))
            ->orderBy('name')->get(['id', 'name']) ?? collect();
        $room = $request->integer('room');
        abort_if($request->filled('room') && ! $rooms->contains('id', $room), 403);
        $ids = $room ? [$room] : $rooms->pluck('id')->all();
        $permissions = $tasks->whereIn('class_id', $ids)->groupBy('class_id');
        $allowed = fn (array $actions) => array_map(intval(...), array_values($admin ? $ids : $permissions
            ->filter(fn ($items) => $items->whereIn('action', $actions)->isNotEmpty())->keys()->all()));

        $now = now('Asia/Jakarta');
        $today = $now->toDateString();
        $start = $year?->start_date->toDateString();
        $end = $year ? min($today, $year->end_date->toDateString()) : null;
        $default = $year && $start <= $today && $today <= $end ? $today : null;
        $date = ['date_format:Y-m-d', "after_or_equal:$start", "before_or_equal:$end"];
        $request->validate([
            'from' => ['required_with:to', ...$date],
            'to' => ['nullable', ...$date, 'after_or_equal:from'],
        ], ['from.*' => 'Pilih tanggal awal dalam semester hingga hari ini.', 'to.*' => 'Periksa tanggal akhir dan urutan rentang.']);
        $from = $request->input('from', $default);
        $to = $request->input('to') ?? $from;
        $summary = null;
        if ($year && $from && $ids) {
            $summary = (new DashboardSummary($year->id, $from, $to, $today))->build(
                $allowed(['attendance.create', 'attendance.edit', 'attendance.verify', 'reports']),
                $allowed(['tardiness', 'reports']),
                $allowed(['violation', 'guidance', 'reports']),
                $request->input('metric')
            );
        }

        return Inertia::render('dashboard', [
            'activeYear' => $years->firstWhere('is_active', true)?->only('name', 'semester'),
            'tasks' => $tasks, 'actions' => SchoolAccess::ACTIONS,
            'years' => $years->map(fn ($y) => ['id' => $y->id, 'name' => $y->name.' · '.($y->semester === 'odd' ? 'Ganjil' : 'Genap')]),
            'year' => $year?->id, 'rooms' => $rooms, 'room' => $room,
            'start' => $start, 'end' => $end, 'from' => $from, 'to' => $to,
            'updated' => $now->format('d/m/Y H:i:s'), 'summary' => $summary,
        ]);
    }
}

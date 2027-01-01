<?php

namespace App\Http\Controllers;

use App\Models\ParentNotification;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FamilyPortalController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'student' => ['sometimes', 'integer', 'min:1'],
            'tab' => ['sometimes', 'in:attendance,discipline,messages'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'message' => ['sometimes', 'integer', 'min:1'],
        ], ['to.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal awal.']);
        $user = $request->user();
        $profiles = $user->students()->with('schoolClass:id,name')->orderBy('full_name')->orderBy('students.id')
            ->get(['students.id', 'full_name', 'class_id'])->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->full_name, 'room' => $s->schoolClass?->name]);
        $id = isset($filters['student']) ? (int) $filters['student'] : $profiles->first()['id'] ?? null;
        abort_if($id !== null && ! $profiles->contains(fn ($profile) => $profile['id'] === $id), 403);
        $tab = $filters['tab'] ?? 'attendance';
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $message = $filters['message'] ?? null;
        abort_if($message && (! $id || $tab !== 'messages'), 403);

        return Inertia::render('portal', [
            'childrenNames' => $profiles->pluck('name'),
            'profiles' => $profiles,
            'student' => $id, 'tab' => $tab, 'from' => $from, 'to' => $to,
            'records' => $id ? $this->records($user, $id, $tab, $from, $to, $message) : [],
        ]);
    }

    /** @return array<string, mixed> */
    private function records(User $user, int $id, string $tab, ?string $from, ?string $to, ?int $message): array
    {
        $dates = fn ($query, $column) => $query->when($from, fn ($q) => $q->where($column, '>=', $from))
            ->when($to, fn ($q) => $q->where($column, '<', CarbonImmutable::parse($to)->addDay()->toDateString()));
        if ($tab === 'attendance') {
            $rows = $dates(DB::table('attendances')->where('student_id', $id)->where('is_verified', true), 'attendance_date')
                ->orderByDesc('attendance_date')->get(['attendance_date as date', 'status'])->map(fn ($row) => ['date' => substr($row->date, 0, 10), 'status' => $row->status]);

            return ['items' => $rows, 'totals' => $rows->countBy('status')];
        }
        $start = $from ? CarbonImmutable::parse($from, 'Asia/Jakarta')->utc() : null;
        $end = $to ? CarbonImmutable::parse($to, 'Asia/Jakarta')->addDay()->utc() : null;
        if ($tab === 'discipline') {
            $late = $dates(DB::table('tardiness_records as t')->join('tardiness_categories as c', 't.tardiness_category_id', '=', 'c.id')
                ->where('t.student_id', $id), 'incident_date')->get(['incident_date', 'arrival_time', 'c.name', 'late_duration_minutes', 't.approved_parent_summary'])
                ->map(fn ($row) => ['date' => substr($row->incident_date, 0, 10).' '.substr($row->arrival_time, 0, 5), 'category' => $row->name, 'minutes' => $row->late_duration_minutes, 'summary' => $row->approved_parent_summary]);
            $violations = DB::table('violation_records as v')->join('violation_categories as c', 'v.violation_category_id', '=', 'c.id')
                ->where('v.student_id', $id)
                ->when($start, fn ($q) => $q->where('incident_datetime', '>=', $start))
                ->when($end, fn ($q) => $q->where('incident_datetime', '<', $end))
                ->get(['incident_datetime', 'c.name', 'v.approved_parent_summary'])
                ->map(fn ($row) => ['date' => CarbonImmutable::parse($row->incident_datetime, 'UTC')->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'), 'category' => $row->name, 'minutes' => null, 'summary' => $row->approved_parent_summary]);

            return ['items' => $late->concat($violations)->sortByDesc('date')->values()];
        }
        $inbox = $this->inbox($user, $id)
            ->when($start, fn ($q) => $q->where('sent_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('sent_at', '<', $end));
        $detail = $message ? (clone $inbox)->where('delivery_status', 'read')->findOrFail($message, ['id', 'message', 'title']) : null;
        $items = $inbox->orderByDesc('sent_at')->get(['id', 'sent_at', 'title', 'delivery_status'])->map(fn ($row) => [
            'id' => $row->id, 'date' => CarbonImmutable::parse($row->sent_at, 'UTC')->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'), 'title' => $row->title, 'unread' => $row->delivery_status === 'sent',
        ]);

        return ['items' => $items, 'detail' => $detail];
    }

    /** @return HasMany<ParentNotification, User> */
    private function inbox(User $user, int $id): HasMany
    {
        return $user->parentNotifications()->where('student_id', $id)->where('channel', 'in_app')
            ->whereIn('delivery_status', ['sent', 'read'])->whereNotNull('sent_at');
    }

    public function read(Request $request, int $student, int $message): RedirectResponse
    {
        $period = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $user = $request->user();
        DB::transaction(function () use ($user, $student, $message) {
            abort_unless($user->parentStudents()->where('student_id', $student)->lockForUpdate()->first() !== null, 403);
            $notification = $this->inbox($user, $student)->lockForUpdate()->findOrFail($message);
            if ($notification->delivery_status === 'sent') {
                $notification->update(['delivery_status' => 'read', 'read_at' => $notification->read_at ?? now()]);
            }
        }, 3);

        return to_route('portal', ['student' => $student, 'tab' => 'messages', 'message' => $message, ...$period]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Actions\NotifyParent;
use App\Models\ParentNotification;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ParentNotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->validate(['status' => 'sometimes|in:failed,queued,sent,read'])['status'] ?? null;
        $base = ParentNotification::where('channel', 'in_app')->whereIn('notification_type', ['tardiness', 'violation']);
        $counts = (clone $base)->selectRaw('delivery_status, COUNT(*) as total')->groupBy('delivery_status')->pluck('total', 'delivery_status');
        $messages = $base->when($status, fn ($q) => $q->where('delivery_status', $status))
            ->with(['student:id,student_number,full_name', 'parentUser:id,name',
                'student.parents' => fn ($q) => $q->wherePivot('is_primary_contact', true)->with('role:id,code')->select('users.id', 'users.name', 'users.is_active', 'users.role_id')])
            ->latest('id')->simplePaginate(20)->withQueryString()
            ->through(function (ParentNotification $message) {
                $student = $message->student;
                $contact = Student::eligibleContact($student->parents);

                return $message->only('id', 'title', 'delivery_status', 'attempt', 'failure_reason', 'created_at', 'sent_at', 'read_at') + [
                    'student' => $student->only('id', 'student_number', 'full_name'),
                    'recipient' => $message->parentUser?->name,
                    'contact' => $contact?->only('id', 'name'),
                    'incident' => $message->tardiness_record_id ?? $message->violation_record_id,
                ];
            });

        return Inertia::render('parent-notifications', compact('messages', 'counts', 'status') + ['result' => $request->session()->get('result')]);
    }

    public function retry(Request $request, int $id): RedirectResponse
    {
        $request->validate(['contact' => 'required|integer|min:1', 'attempt' => 'required|integer|min:0']);
        $result = DB::transaction(function () use ($request, $id) {
            $message = ParentNotification::where('channel', 'in_app')->whereIn('notification_type', ['tardiness', 'violation'])->lockForUpdate()->findOrFail($id);
            if ($message->delivery_status !== 'failed' || $message->attempt !== $request->integer('attempt')) {
                return 'Status sudah berubah. Tidak ada pengiriman tambahan.';
            }
            $student = $message->student()->lockForUpdate()->firstOrFail();
            $parent = $student->primaryContact(true);
            if (! $parent || $parent->id !== $request->integer('contact')) {
                throw ValidationException::withMessages(['contact' => 'Kontak utama berubah atau belum valid. Tinjau kembali penerima.']);
            }
            $message->update(['parent_user_id' => $parent->id, 'delivery_status' => 'queued', 'failure_reason' => null, 'attempt' => $message->attempt + 1]);
            NotifyParent::dispatch($message);

            return 'Pemberitahuan masuk antrean. Muat ulang untuk memeriksa status terbaru.';
        }, 3);

        return back()->with('result', $result);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\ParentStudent;
use App\Models\Student;
use App\Models\User;
use App\SecurityAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudentParentController extends Controller
{
    public function index(Request $request, Student $student): Response
    {
        $search = $request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '';
        $links = $student->parentStudents()->with('parentUser:id,name,email,is_active,role_id', 'parentUser.role:id,code')->get();

        return Inertia::render('student-parents', [
            'student' => $student->only('id', 'full_name', 'student_number') + ['room' => $student->schoolClass?->name],
            'links' => $links->map(function (ParentStudent $link) {
                $user = $link->parentUser;

                return $link->only('id', 'relationship', 'is_primary_contact') + [
                    'account' => $user->only('id', 'name', 'email'),
                    'active' => $user->is_active && $user->role?->code === 'orang_tua',
                ];
            }),
            'search' => $search,
            'accounts' => $search === '' ? [] : User::where('is_active', true)->whereHas('role', fn ($q) => $q->where('code', 'orang_tua'))
                ->where(fn ($q) => $q->whereLike('name', "%$search%")->orWhereLike('email', "%$search%"))
                ->orderBy('name')->orderBy('id')->limit(20)->get(['id', 'name', 'email']),
        ]);
    }

    public function save(Request $request, Student $student, ?int $link = null): RedirectResponse
    {
        $data = $request->validate([
            'parent_user_id' => ['required', 'integer'],
            'relationship' => ['required', 'in:father,mother,guardian'],
            'is_primary_contact' => ['required', 'boolean'],
        ], ['relationship.in' => 'Pilih hubungan yang tersedia.']);
        DB::transaction(function () use ($student, $request, $data, $link) {
            $parent = User::lockForUpdate()->whereKey($data['parent_user_id'])->first();
            if (! $parent?->is_active || $parent->role?->code !== 'orang_tua') {
                throw ValidationException::withMessages(['parent_user_id' => 'Pilih akun wali aktif.']);
            }
            Student::lockForUpdate()->findOrFail($student->id);
            $links = $student->parentStudents()->lockForUpdate()->get();
            $current = $links->firstWhere('parent_user_id', $parent->id);
            if ($link === null && $current) {
                throw ValidationException::withMessages(['parent_user_id' => 'Hubungan sudah ada. Gunakan Ubah untuk memperbaruinya.']);
            }
            abort_if($link !== null && $current?->id !== $link, 404);
            foreach ($links as $other) {
                $keepPrimary = $other->id === $link ? (bool) $data['is_primary_contact'] : ! $data['is_primary_contact'];
                if ($other->is_primary_contact && ! $keepPrimary) {
                    $this->stopDelivery($other);
                    $other->update(['is_primary_contact' => false]);
                    SecurityAudit::record("family.demote.$student->id", $other->parentUser, $request->user());
                }
            }
            if ($current) {
                $current->update($data);
            } else {
                $student->parentStudents()->create($data);
            }
            $event = $link ? 'update' : 'link';
            $contact = $data['is_primary_contact'] ? 'primary' : 'secondary';
            SecurityAudit::record("family.$event.$student->id.{$data['relationship']}.$contact", $parent, $request->user());
        }, 3);

        return to_route('students.parents.index', $student);
    }

    public function destroy(Request $request, Student $student, int $link): RedirectResponse
    {
        $request->validate(['confirmed' => ['accepted']]);
        DB::transaction(function () use ($student, $link, $request) {
            Student::lockForUpdate()->findOrFail($student->id);
            $relation = $student->parentStudents()->lockForUpdate()->findOrFail($link);
            $this->stopDelivery($relation);
            SecurityAudit::record("family.unlink.$student->id", $relation->parentUser, $request->user());
            $relation->delete();
        }, 3);

        return to_route('students.parents.index', $student);
    }

    private function stopDelivery(ParentStudent $link): void
    {
        DB::table('parent_notifications')->where('student_id', $link->student_id)
            ->where('parent_user_id', $link->parent_user_id)->where('delivery_status', 'queued')
            ->update(['delivery_status' => 'failed', 'failure_reason' => 'Hubungan wali atau kontak utama berubah.']);
    }
}

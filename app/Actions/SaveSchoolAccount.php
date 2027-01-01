<?php

namespace App\Actions;

use App\Models\Role;
use App\Models\User;
use App\SchoolAccess;
use App\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class SaveSchoolAccount
{
    /** @param array<string,mixed> $data */
    public function __invoke(int $actorId, array $data, ?User $user): User
    {
        return DB::transaction(function () use ($actorId, $data, $user) {
            // Serialize role changes before checking the last active administrator.
            $admin = Role::where('code', 'admin')->lockForUpdate()->firstOrFail();
            $actor = User::lockForUpdate()->findOrFail($actorId);
            abort_unless($actor->can('manage-accounts'), 403);
            $account = $user ? User::lockForUpdate()->findOrFail($user->id) : new User;
            $previous = $user ? SchoolAccess::snapshot($account) : null;
            $role = Role::whereCode($data['role'])->firstOrFail();
            if ($user && $account->role_id === $admin->id && $account->is_active && (! $data['is_active'] || $role->id !== $admin->id) && ! $admin->users()->where('is_active', true)->whereKeyNot($account->id)->exists()) {
                throw ValidationException::withMessages(['role' => 'Administrator aktif terakhir tidak dapat dinonaktifkan atau diganti perannya.']);
            }
            if ($user && (! $data['is_active'] || $role->id !== $account->role_id) && ($account->pendingHomeroomClasses()->exists() || $account->parentStudents()->where('is_primary_contact', true)->exists())) {
                throw ValidationException::withMessages(['role' => 'Ganti wali kelas atau kontak utama terlebih dahulu.']);
            }
            if ($user && $account->officer_type !== ($data['officer_type'] ?? null) && ($data['officer_type'] ?? null) !== 'homeroom_teacher' && $account->pendingHomeroomClasses()->exists()) {
                throw ValidationException::withMessages(['officer_type' => 'Ganti wali kelas terlebih dahulu sebelum mengubah jenis petugas.']);
            }
            $account->fill(['name' => $data['name'], 'email' => $data['email'], 'username' => $data['username'] ?? null]);
            if (! $user) {
                $account->password = Hash::make($data['password']);
            }
            if ($account->isDirty('email')) {
                $account->email_verified_at = null;
            }
            $account->role_id = $role->id;
            $account->officer_type = $data['officer_type'] ?? null;
            $account->is_active = $data['is_active'];
            if ($role->code !== 'admin') {
                $account->must_setup_two_factor = false;
            }
            if ($user && (! $account->is_active || $account->isDirty('role_id'))) {
                $account->revokeSessionsAndTokens();
            } else {
                $account->save();
            }
            SecurityAudit::record($user ? 'account.updated' : 'account.created', $account, $actor);
            if ($user) {
                foreach (['email' => 'email.changed', 'role_id' => 'role.changed', 'is_active' => $account->is_active ? 'account.enabled' : 'account.disabled'] as $key => $event) {
                    if ($account->wasChanged($key)) {
                        SecurityAudit::record($event, $account, $actor);
                    }
                }
            }
            if (array_key_exists('permissions', $data) || $role->code !== 'guru_petugas' || $account->officer_type === 'student_council') {
                $this->replacePermissions($account, $data['permissions'] ?? []);
            }
            if (($previous['permissions'] ?? []) != SchoolAccess::permissions($account)) {
                SecurityAudit::record('permissions.changed', $account, $actor);
            }
            SchoolAccess::audit($account, $actor, $previous);

            return $account;
        }, 3);
    }

    /** @param list<array{class_id:int, action:string}> $permissions */
    private function replacePermissions(User $account, array $permissions): void
    {
        $existing = DB::table('class_permissions')->where('user_id', $account->id);
        $generated = (clone $existing)->where('from_homeroom', true)->get()
            ->keyBy(fn ($row) => $row->class_id.'/'.$row->action);
        $existing->delete();
        $rows = [];
        foreach ($permissions as $permission) {
            $key = $permission['class_id'].'/'.$permission['action'];
            $rows[$key] = ['user_id' => $account->id, 'class_id' => $permission['class_id'], 'action' => $permission['action'], 'from_homeroom' => $generated->has($key)];
        }
        if ($rows) {
            DB::table('class_permissions')->insert(array_values($rows));
        }
    }
}

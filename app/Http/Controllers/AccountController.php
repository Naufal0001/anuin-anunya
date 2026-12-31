<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\SchoolAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $accounts = User::query()->with('role:id,code')->withExists(['homeroomClasses', 'parentStudents as primary_contact_exists' => fn ($q) => $q->where('is_primary_contact', true)])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")->orWhere('username', 'like', "%$search%")))
            ->when($request->filled('role'), fn ($q) => $q->whereRelation('role', 'code', $request->string('role')->toString()))
            ->when($request->filled('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();
        $permissions = DB::table('class_permissions')->whereIn('user_id', $accounts->getCollection()->modelKeys())->get(['user_id', 'class_id', 'action'])->groupBy('user_id');

        return Inertia::render('accounts', [
            'accounts' => $accounts->through(fn (User $u) => [...$u->only(['id', 'name', 'email', 'username', 'is_active', 'officer_type', 'last_login_at', 'homeroom_classes_exists', 'primary_contact_exists']), 'role' => $u->role?->code, 'permissions' => $permissions->get($u->id, [])]),
            'roles' => Role::whereIn('code', SchoolAccess::ROLES)->pluck('name', 'code'),
            'types' => SchoolAccess::TYPES, 'actions' => SchoolAccess::ACTIONS,
            'classes' => DB::table('classes as c')->join('academic_years as y', 'c.academic_year_id', '=', 'y.id')->orderByDesc('y.start_date')->orderBy('c.name')->get(['c.id', 'c.name', 'y.name as year', 'y.semester']),
            'filters' => $request->only('q', 'role', 'active'), 'notice' => session('notice'),
        ]);
    }

    public function save(Request $request, ?User $user = null): RedirectResponse
    {
        $request->merge(['email' => Str::lower($request->string('email')->toString())]);
        $staff = $request->input('role') === 'guru_petugas';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'username' => ['nullable', 'string', 'max:50', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(SchoolAccess::ROLES), 'exists:roles,code'],
            'is_active' => ['required', 'boolean'],
            'officer_type' => [$staff ? 'required' : 'prohibited', 'nullable', Rule::in(array_keys(SchoolAccess::TYPES))],
            'permissions' => [$staff && $request->officer_type !== 'student_council' ? 'sometimes' : 'prohibited', 'array'],
            'permissions.*' => ['array:class_id,action'],
            'permissions.*.class_id' => ['required', 'integer', 'exists:classes,id'],
            'permissions.*.action' => ['required', Rule::in(array_keys(SchoolAccess::ACTIONS))],
        ]);
        $account = DB::transaction(function () use ($request, $data, $user) {
            // Serialize role changes before checking the last active administrator.
            $admin = Role::where('code', 'admin')->lockForUpdate()->firstOrFail();
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->can('manage-accounts'), 403);
            $account = $user ? User::lockForUpdate()->findOrFail($user->id) : new User;
            $previous = $user ? SchoolAccess::snapshot($account) : null;
            $role = Role::whereCode($data['role'])->firstOrFail();
            if ($user && $account->role_id === $admin->id && $account->is_active && (! $data['is_active'] || $role->id !== $admin->id) && ! $admin->users()->where('is_active', true)->whereKeyNot($account->id)->exists()) {
                throw ValidationException::withMessages(['role' => 'Administrator aktif terakhir tidak dapat dinonaktifkan atau diganti perannya.']);
            }
            if ($user && (! $data['is_active'] || $role->id !== $account->role_id) && ($account->homeroomClasses()->exists() || $account->parentStudents()->where('is_primary_contact', true)->exists())) {
                throw ValidationException::withMessages(['role' => 'Ganti wali kelas atau kontak utama terlebih dahulu.']);
            }
            $account->fill(['name' => $data['name'], 'email' => $data['email'], 'username' => $data['username'] ?? null]);
            if (! $user) {
                $account->password = Str::random(64);
            }
            if ($account->isDirty('email')) {
                $account->email_verified_at = null;
            }
            $account->role_id = $role->id;
            $account->officer_type = $data['officer_type'] ?? null;
            $account->is_active = $data['is_active'];
            if (! $account->is_active) {
                $account->remember_token = null;
                if ($user && config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $account->id)->delete();
                }
            }
            $account->save();
            DB::table('class_permissions')->where('user_id', $account->id)->delete();
            $rows = [];
            foreach ($data['permissions'] ?? [] as $permission) {
                $rows[$permission['class_id'].'/'.$permission['action']] = ['user_id' => $account->id, 'class_id' => $permission['class_id'], 'action' => $permission['action']];
            }
            if ($rows) {
                DB::table('class_permissions')->insert(array_values($rows));
            }
            SchoolAccess::audit($account, $actor, $previous);

            return $account;
        }, 3);
        $notice = 'Perubahan akun disimpan.';
        if (! $user) {
            try {
                $sent = Password::sendResetLink(['email' => $account->email]) === Password::RESET_LINK_SENT;
            } catch (\Throwable $e) {
                report($e);
                $sent = false;
            }
            $notice = $sent ? 'Akun dibuat. Tautan penetapan kata sandi dikirim.' : 'Akun dibuat. Pengiriman gagal, gunakan pemulihan kata sandi.';
        }
        if ($account->is($request->user()) && ! $account->can('manage-accounts')) {
            return to_route('home');
        }

        return back()->with('notice', $notice);
    }
}

<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\ResetTwoFactor;
use App\Actions\SaveSchoolAccount;
use App\Concerns\PasswordValidationRules;
use App\Models\Role;
use App\Models\User;
use App\SchoolAccess;
use App\SecurityAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    use PasswordValidationRules;

    public function resetTwoFactor(Request $request, User $user, ResetTwoFactor $reset): RedirectResponse
    {
        $request->validate(['current_password' => $this->currentPasswordRules()], [
            'current_password.current_password' => 'Kata sandi admin salah.',
        ]);
        DB::transaction(function () use ($request, $user, $reset) {
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->can('manage-accounts'), 403);
            $account = User::lockForUpdate()->findOrFail($user->id);
            abort_unless(in_array($account->role?->code, ['guru_petugas', 'orang_tua'], true), 403);
            if (! $account->hasEnabledTwoFactorAuthentication()) {
                throw ValidationException::withMessages(['current_password' => '2FA akun ini sudah nonaktif.']);
            }
            $reset($account, $actor);
        }, 3);

        return back()->with('notice', '2FA direset. Pengguna dapat masuk dengan kata sandi yang sama dan mengaktifkan kembali 2FA di pengaturan keamanan.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        abort_if($request->user()->is($user), 403);
        $request->validate(['current_password' => $this->currentPasswordRules()]);
        $data = $request->validate(['password' => $this->passwordRules($user)]);

        DB::transaction(function () use ($request, $user, $data) {
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->can('manage-accounts'), 403);
            $account = User::lockForUpdate()->findOrFail($user->id);
            $account->resetAccountPassword($data['password']);
            SecurityAudit::record('password.reset', $account, $actor);
        }, 3);

        return back()->with('notice', 'Kata sandi berhasil direset.');
    }

    public function index(Request $request): Response
    {
        $search = trim($request->string('q')->toString());
        $accounts = User::query()->with('role:id,code')->withExists(['pendingHomeroomClasses as homeroom_classes_exists', 'parentStudents as primary_contact_exists' => fn ($q) => $q->where('is_primary_contact', true)])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")->orWhere('username', 'like', "%$search%")))
            ->when($request->filled('role'), fn ($q) => $q->whereRelation('role', 'code', $request->string('role')->toString()))
            ->when($request->filled('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();
        $permissions = DB::table('class_permissions')->whereIn('user_id', $accounts->getCollection()->modelKeys())->get(['user_id', 'class_id', 'action'])->groupBy('user_id')
            ->map(fn ($rows) => $rows->map(fn ($row) => ['class_id' => $row->class_id, 'action' => $row->action]));
        $today = now('Asia/Jakarta')->toDateString();

        return Inertia::render('accounts', [
            'accounts' => $accounts->through(fn (User $u) => [...$u->only(['id', 'name', 'email', 'username', 'is_active', 'officer_type', 'last_login_at', 'homeroom_classes_exists', 'primary_contact_exists']), 'role' => $u->role?->code, 'two_factor_enabled' => $u->hasEnabledTwoFactorAuthentication(), 'must_setup_two_factor' => $u->must_setup_two_factor, 'permissions' => $permissions->get($u->id, [])]),
            'roles' => Role::whereIn('code', SchoolAccess::ROLES)->pluck('name', 'code'),
            'types' => SchoolAccess::TYPES, 'actions' => SchoolAccess::ACTIONS,
            'templates' => SchoolAccess::templates(),
            'classes' => DB::table('classes as c')->join('academic_years as y', 'c.academic_year_id', '=', 'y.id')
                ->select(['c.id', 'c.name', 'y.name as year', 'y.semester'])
                ->selectRaw('CASE WHEN y.is_active = ? AND ? BETWEEN DATE(y.start_date) AND DATE(y.end_date) THEN 1 ELSE 0 END AS in_period', [true, $today])
                ->orderByDesc('y.start_date')->orderBy('c.name')->get(),
            'filters' => $request->only('q', 'role', 'active'), 'notice' => session('notice'),
        ]);
    }

    public function save(Request $request, SaveSchoolAccount $save, ?User $user = null): RedirectResponse
    {
        $request->merge(['email' => Str::lower($request->string('email')->toString())]);
        $staff = $request->input('role') === 'guru_petugas';
        $data = $request->validate([
            'current_password' => $this->currentPasswordRules(),
            'password' => $user ? ['prohibited'] : $this->passwordRules(),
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
        ], [
            'email.unique' => 'Email sudah digunakan oleh akun lain.',
            'username.unique' => 'Nama pengguna sudah digunakan oleh akun lain.',
            'current_password.current_password' => 'Kata sandi admin salah.',
        ]);
        $account = $save($request->user()->id, $data, $user);
        $notice = $user ? 'Perubahan akun disimpan.' : 'Akun dibuat. Sampaikan kata sandi secara pribadi kepada pengguna.';
        if ($account->is($request->user()) && ! $account->can('manage-accounts')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login');
        }

        return back()->with('notice', $notice);
    }
}

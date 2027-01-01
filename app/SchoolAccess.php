<?php

namespace App;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Features;

class SchoolAccess
{
    const ROLES = ['admin', 'guru_petugas', 'orang_tua'];

    const TYPES = ['duty_teacher' => 'Guru piket', 'counselor' => 'Guru BK', 'student_council' => 'OSIS', 'homeroom_teacher' => 'Wali kelas', 'student_affairs' => 'Kesiswaan'];

    const ACTIONS = ['view' => 'Daftar siswa', 'attendance.create' => 'Input presensi', 'attendance.edit' => 'Koreksi draf', 'attendance.verify' => 'Verifikasi', 'tardiness' => 'Keterlambatan', 'violation' => 'Pelanggaran', 'guidance' => 'Pembinaan', 'history' => 'Riwayat', 'reports' => 'Laporan'];

    // Form defaults only. Authorization always uses the saved class permissions.
    const PERMISSION_TEMPLATES = [
        'duty_teacher' => ['view', 'attendance.create', 'tardiness', 'violation'],
        'counselor' => ['view', 'violation', 'guidance', 'reports'],
        'student_council' => [],
        'homeroom_teacher' => ['view', 'attendance.create', 'attendance.verify', 'tardiness', 'violation', 'guidance', 'history', 'reports'],
        'student_affairs' => ['view', 'attendance.verify', 'tardiness', 'violation', 'guidance', 'reports'],
    ];

    /** @return array<string, list<string>> */
    public static function templates(): array
    {
        $templates = self::PERMISSION_TEMPLATES;
        $latest = DB::table('permission_template_versions')
            ->selectRaw('MAX(id)')->groupBy('officer_type');
        $versions = DB::table('permission_template_versions')->whereIn('id', $latest)->get();
        foreach ($versions as $version) {
            if ($version->officer_type !== 'student_council' && isset($templates[$version->officer_type])) {
                $templates[$version->officer_type] = json_decode($version->actions, true, flags: JSON_THROW_ON_ERROR);
            }
        }

        return $templates;
    }

    public static function role(User $user): ?string
    {
        return $user->is_active && ! $user->requiresTwoFactorSetup() && (! Features::enabled(Features::emailVerification()) || $user->hasVerifiedEmail()) ? $user->role?->code : null;
    }

    // A class belongs to exactly one academic year and semester.
    public static function scope(User $user): Builder
    {
        $today = now('Asia/Jakarta')->toDateString();

        return DB::table('class_permissions as p')->join('classes as c', 'c.id', '=', 'p.class_id')
            ->join('academic_years as y', 'y.id', '=', 'c.academic_year_id')
            ->where('p.user_id', $user->id)->whereIn('p.action', array_keys(self::ACTIONS))
            ->where('y.is_active', true)->whereDate('y.start_date', '<=', $today)->whereDate('y.end_date', '>=', $today)
            ->when(self::role($user) !== 'guru_petugas' || ! $user->officer_type || $user->officer_type === 'student_council', fn ($q) => $q->whereRaw('1=0'));
    }

    public static function dashboard(User $user): bool
    {
        return self::role($user) === 'admin' || (self::role($user) === 'guru_petugas' && self::scope($user)->exists());
    }

    public static function destination(User $user): string
    {
        if ($user->requiresTwoFactorSetup()) {
            return 'two-factor.setup';
        }
        if (Features::enabled(Features::emailVerification()) && ! $user->hasVerifiedEmail()) {
            return 'verification.notice';
        }
        if (self::role($user) === 'orang_tua') {
            return 'portal';
        }

        return self::dashboard($user) ? 'dashboard' : 'unassigned';
    }

    /** @return array<int, \stdClass> */
    public static function permissions(User $user): array
    {
        return DB::table('class_permissions')->where('user_id', $user->id)->orderBy('class_id')->orderBy('action')->get(['class_id', 'action'])->all();
    }

    /** @return array<string,mixed> */
    public static function snapshot(User $user): array
    {
        return [...$user->only(['role_id', 'officer_type', 'is_active']), 'permissions' => self::permissions($user)];
    }

    /** @param array<string,mixed>|null $previous */
    public static function audit(User $user, ?User $actor, ?array $previous): void
    {
        DB::table('access_logs')->insert(['actor_id' => $actor?->id, 'user_id' => $user->id, 'previous' => $previous ? json_encode($previous) : null, 'current_access' => json_encode(self::snapshot($user))]);
    }
}

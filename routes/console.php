<?php

use App\Actions\Fortify\ResetTwoFactor;
use App\Models\Role;
use App\Models\User;
use App\PasswordPolicy;
use App\SchoolAccess;
use App\SecurityAudit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('school:admin {email} {name}', function () {
    $name = $this->argument('name');
    $email = $this->argument('email');
    if (! is_string($name) || ! is_string($email)) {
        return 1;
    }
    $data = Validator::make(['name' => trim($name), 'email' => Str::lower(trim($email))], ['email' => 'required|email|max:255|unique:users', 'name' => 'required|string|max:255'])->validate();
    $password = $this->secret('Kata sandi awal (minimal 15 karakter)', false);
    $check = Validator::make(['password' => $password, 'password_confirmation' => $this->secret('Ulangi kata sandi', false)], ['password' => PasswordPolicy::rules()]);
    if ($check->fails()) {
        $this->error($check->errors()->first('password'));

        return 1;
    }
    $created = DB::transaction(function () use ($data, $password) {
        $role = Role::where('code', 'admin')->lockForUpdate()->firstOrFail();
        if ($role->users()->exists()) {
            return false;
        }
        $admin = new User([...$data, 'password' => Hash::make($password)]);
        $admin->role()->associate($role);
        $admin->is_active = true;
        $admin->save();
        SchoolAccess::audit($admin, null, null);
        SecurityAudit::record('account.created', $admin);

        return true;
    });
    if (! $created) {
        $this->error('Admin sudah tersedia.');

        return 1;
    }
    $this->info('Admin dibuat. Masuk dan aktifkan autentikasi dua faktor.');

    return 0;
})->purpose('Buat administrator pertama setelah db:seed');

Artisan::command('school:reset-admin {email}', function () {
    $email = $this->argument('email');
    if (! is_string($email)) {
        return 1;
    }
    $admins = User::query()->where('email', Str::lower(trim($email)))
        ->where('is_active', true)->whereRelation('role', 'code', 'admin');
    $admin = $admins->first();
    if (! $admin) {
        $this->error('Administrator aktif dengan email tersebut tidak ditemukan.');

        return 1;
    }

    $password = $this->secret('Kata sandi baru (minimal '.PasswordPolicy::minimum($admin).' karakter)', false);
    $check = Validator::make(['password' => $password, 'password_confirmation' => $this->secret('Ulangi kata sandi baru', false)], ['password' => PasswordPolicy::rules($admin)]);
    if ($check->fails()) {
        $this->error($check->errors()->first('password'));

        return 1;
    }

    $reset = DB::transaction(function () use ($admins, $admin, $password) {
        $account = $admins->whereKey($admin->id)->lockForUpdate()->first();
        if (! $account) {
            return false;
        }
        $account->resetAccountPassword($password);
        SecurityAudit::record('password.reset_console', $account);

        return true;
    });
    if (! $reset) {
        $this->error('Data administrator berubah. Reset dibatalkan.');

        return 1;
    }

    $this->info('Kata sandi admin direset. Gunakan kata sandi baru untuk masuk.');

    return 0;
})->purpose('Reset kata sandi administrator aktif');

Artisan::command('school:reset-admin-2fa {email}', function () {
    $email = $this->argument('email');
    if (! is_string($email)) {
        return 1;
    }
    $admins = User::query()->where('email', Str::lower(trim($email)))
        ->where('is_active', true)->whereRelation('role', 'code', 'admin');
    $admin = $admins->first();
    if (! $admin || ! $admin->hasEnabledTwoFactorAuthentication()) {
        $this->error('Administrator aktif dengan 2FA terkonfirmasi tidak ditemukan.');

        return 1;
    }

    $this->warn("2FA, kode pemulihan, dan sesi lama untuk {$admin->email} akan dicabut. Kata sandi tetap sama.");
    if (! $this->confirm('Identitas admin sudah diverifikasi dan reset 2FA dilanjutkan?')) {
        $this->info('Reset dibatalkan.');

        return 1;
    }

    $reset = DB::transaction(function () use ($admins, $admin) {
        $account = $admins->whereKey($admin->id)->lockForUpdate()->first();
        if (! $account || ! $account->hasEnabledTwoFactorAuthentication() || $account->two_factor_secret !== $admin->two_factor_secret) {
            return false;
        }

        app(ResetTwoFactor::class)($account, null);

        return true;
    });
    if (! $reset) {
        $this->error('Data administrator atau 2FA berubah. Reset dibatalkan.');

        return 1;
    }
    $this->info('2FA direset. Masuk dan pasang ulang autentikator untuk membuka akses sekolah.');

    return 0;
})->purpose('Reset autentikasi dua faktor administrator aktif');

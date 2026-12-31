<?php

use App\Models\Role;
use App\Models\User;
use App\SchoolAccess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('school:admin {email} {name}', function () {
    $name = $this->argument('name');
    $email = $this->argument('email');
    if (! is_string($name) || ! is_string($email)) {
        return 1;
    }
    $data = Validator::make(['name' => trim($name), 'email' => Str::lower(trim($email))], ['email' => 'required|email|max:255|unique:users', 'name' => 'required|string|max:255'])->validate();
    $password = $this->secret('Kata sandi awal (minimal 12 karakter)');
    if (strlen((string) $password) < 12 || $password !== $this->secret('Ulangi kata sandi')) {
        $this->error('Kata sandi terlalu pendek atau tidak cocok.');

        return 1;
    }
    $created = DB::transaction(function () use ($data, $password) {
        $role = Role::where('code', 'admin')->lockForUpdate()->firstOrFail();
        if ($role->users()->exists()) {
            return false;
        }
        $admin = new User([...$data, 'password' => $password]);
        $admin->role()->associate($role);
        $admin->is_active = true;
        $admin->save();
        SchoolAccess::audit($admin, null, null);

        return true;
    });
    if (! $created) {
        $this->error('Admin sudah tersedia.');

        return 1;
    }
    $this->info('Admin dibuat. Masuk dan minta tautan verifikasi email.');

    return 0;
})->purpose('Buat administrator pertama setelah db:seed');

<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['admin' => 'Administrator', 'guru_petugas' => 'Guru / Petugas', 'orang_tua' => 'Orang tua / Wali'] as $code => $name) {
            Role::updateOrCreate(['code' => $code], ['name' => $name, 'is_read_only' => $code === 'orang_tua']);
        }
    }
}

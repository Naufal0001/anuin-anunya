<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_permissions', function (Blueprint $table) {
            $table->boolean('from_homeroom')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('class_permissions', function (Blueprint $table) {
            $table->dropColumn('from_homeroom');
        });
    }
};

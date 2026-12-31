<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->constrained('roles')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('username', 50)->nullable()->unique();
            $table->string('phone_number', 25)->nullable();
            $table->enum('officer_type', ['duty_teacher', 'counselor', 'student_council', 'homeroom_teacher', 'student_affairs'])->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->index(['role_id']);
            $table->index(['is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropIndex(['role_id']);
            $table->dropIndex(['is_active']);
            $table->dropUnique(['username']);
            $table->dropColumn(['role_id', 'username', 'phone_number', 'officer_type', 'is_active', 'last_login_at']);
        });
    }
};

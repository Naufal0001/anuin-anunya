<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('student_number', 30)->unique();
            $table->string('national_student_number', 20)->nullable()->unique();
            $table->string('biometric_user_id', 50)->nullable()->unique();
            $table->string('full_name', 120);
            $table->enum('gender', ['male', 'female']);
            $table->enum('status', ['active', 'graduated', 'transferred', 'inactive'])->default('active');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['class_id']);
            $table->index(['status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('homeroom_teacher_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('name', 30);
            $table->smallInteger('grade_level');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->unique(['academic_year_id', 'name']);
            $table->index(['homeroom_teacher_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};

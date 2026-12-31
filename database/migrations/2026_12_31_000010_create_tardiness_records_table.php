<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tardiness_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('attendance_id')->nullable()->unique()->constrained('attendances')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('tardiness_category_id')->constrained('tardiness_categories')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->date('incident_date');
            $table->time('arrival_time');
            $table->time('scheduled_time');
            $table->integer('late_duration_minutes');
            $table->text('reason')->nullable();
            $table->text('follow_up_action')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['student_id', 'incident_date']);
            $table->index(['tardiness_category_id']);
            $table->index(['academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tardiness_records');
    }
};

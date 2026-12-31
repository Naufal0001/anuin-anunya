<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('violation_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('academic_years')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('violation_category_id')->constrained('violation_categories')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('incident_datetime');
            $table->string('location', 100)->nullable();
            $table->text('description');
            $table->string('evidence_url', 255)->nullable();
            $table->text('follow_up_action')->nullable();
            $table->enum('status', ['recorded', 'under_guidance', 'resolved'])->default('recorded');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['student_id', 'incident_datetime']);
            $table->index(['violation_category_id']);
            $table->index(['academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('violation_records');
    }
};

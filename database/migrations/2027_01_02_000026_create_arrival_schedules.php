<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arrival_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->date('effective_date');
            $table->time('scheduled_time');
            $table->unsignedSmallInteger('tolerance');
            $table->unique(['academic_year_id', 'effective_date']);
        });
        Schema::table('attendances', fn (Blueprint $table) => $table->time('scheduled_time')->nullable());
        Schema::table('tardiness_records', fn (Blueprint $table) => $table->json('frequency_counts')->nullable());
    }

    public function down(): void
    {
        Schema::table('tardiness_records', fn (Blueprint $table) => $table->dropColumn('frequency_counts'));
        Schema::table('attendances', fn (Blueprint $table) => $table->dropColumn('scheduled_time'));
        Schema::dropIfExists('arrival_schedules');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_sync_logs', function (Blueprint $table) {
            $table->unsignedInteger('skipped_records')->default(0);
            $table->json('row_results')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_sync_logs', function (Blueprint $table) {
            $table->dropColumn(['skipped_records', 'row_results']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained('biometric_devices')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->enum('sync_method', ['auto_sync', 'manual_sync', 'file_import']);
            $table->string('source_filename', 255)->nullable();
            $table->integer('total_records')->default(0);
            $table->integer('success_records')->default(0);
            $table->integer('failed_records')->default(0);
            $table->enum('status', ['successful', 'partially_failed', 'failed']);
            $table->text('error_message')->nullable();
            $table->timestamp('synced_at')->useCurrent();
            $table->index(['device_id']);
            $table->index(['synced_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_sync_logs');
    }
};

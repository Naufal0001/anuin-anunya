<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parent_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('parent_user_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('tardiness_record_id')->nullable()->constrained('tardiness_records')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('violation_record_id')->nullable()->constrained('violation_records')->cascadeOnUpdate()->nullOnDelete();
            $table->enum('notification_type', ['tardiness', 'violation', 'attendance_summary']);
            $table->enum('channel', ['in_app', 'whatsapp', 'email', 'sms'])->default('in_app');
            $table->string('title', 150);
            $table->text('message');
            $table->enum('delivery_status', ['queued', 'sent', 'failed', 'read'])->default('queued');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['parent_user_id', 'delivery_status']);
            $table->index(['student_id', 'created_at']);
            $table->index(['tardiness_record_id']);
            $table->index(['violation_record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parent_notifications');
    }
};

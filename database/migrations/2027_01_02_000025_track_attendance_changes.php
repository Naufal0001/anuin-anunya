<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(0);
            $table->time('arrival_cutoff')->nullable();
        });
        Schema::create('attendance_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('event', 16);
            $table->text('reason')->nullable();
            $table->json('before_state')->nullable();
            $table->json('after_state');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_changes');
        Schema::table('attendances', fn (Blueprint $table) => $table->dropColumn(['revision', 'arrival_cutoff']));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tardiness_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 80);
            $table->enum('criteria_type', ['duration', 'frequency', 'combined']);
            $table->integer('min_late_minutes')->nullable();
            $table->integer('max_late_minutes')->nullable();
            $table->integer('min_frequency_in_period')->nullable();
            $table->integer('frequency_period_days')->nullable();
            $table->boolean('notify_parent')->default(false);
            $table->text('default_action')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tardiness_categories');
    }
};

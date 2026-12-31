<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('violation_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->enum('category_group', ['uniform', 'discipline', 'other']);
            $table->string('name', 120);
            $table->enum('severity_level', ['minor', 'moderate', 'major'])->default('minor');
            $table->boolean('notify_parent')->default(false);
            $table->text('default_sanction')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['category_group']);
            $table->index(['severity_level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('violation_categories');
    }
};

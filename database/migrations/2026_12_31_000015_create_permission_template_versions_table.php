<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_template_versions', function (Blueprint $table) {
            $table->id();
            $table->string('officer_type', 40);
            $table->json('actions');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['officer_type', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_template_versions');
    }
};

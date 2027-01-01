<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['tardiness_records', 'violation_records'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                // Only text approved for families belongs here. Never copy internal notes.
                $table->text('approved_parent_summary')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['tardiness_records', 'violation_records'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('approved_parent_summary'));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DATES = ['attendances' => 'attendance_date', 'tardiness_records' => 'incident_date', 'violation_records' => 'incident_datetime'];

    public function up(): void
    {
        if (DB::table('academic_years')->where('is_active', true)->count() > 1) {
            throw new RuntimeException('Pilih satu semester aktif sebelum menjalankan migrasi.');
        }
        Schema::table('academic_years', function (Blueprint $table) {
            $table->integer('active_slot')->nullable()->virtualAs('CASE WHEN is_active THEN 1 ELSE NULL END')->unique();
        });

        // Include bulk imports and hold the period lock until the write commits.
        foreach (self::DATES as $table => $column) {
            foreach (['insert', 'update'] as $event) {
                $trigger = "CREATE TRIGGER {$table}_period_{$event} BEFORE {$event} ON {$table} FOR EACH ROW";
                $period = "SELECT id FROM academic_years WHERE id = NEW.academic_year_id AND is_active = 1
                    AND DATE(NEW.{$column}) BETWEEN DATE(start_date) AND DATE(end_date)";
                $message = 'Tanggal pencatatan harus berada dalam semester aktif.';
                if (DB::getDriverName() === 'sqlite') {
                    DB::unprepared("{$trigger} WHEN NOT EXISTS ({$period}) BEGIN SELECT RAISE(ABORT, '{$message}'); END");
                } else {
                    DB::unprepared("{$trigger} BEGIN
                        IF NOT EXISTS ({$period} LOCK IN SHARE MODE) THEN
                            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
                        END IF;
                    END");
                }
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::DATES) as $table) {
            foreach (['insert', 'update'] as $event) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_period_{$event}");
            }
        }
        Schema::table('academic_years', function (Blueprint $table) {
            $table->dropUnique(['active_slot']);
            $table->dropColumn('active_slot');
        });
    }
};

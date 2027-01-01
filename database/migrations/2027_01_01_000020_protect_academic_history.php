<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RECORDS = ['attendances' => 'attendance_date', 'tardiness_records' => 'incident_date', 'violation_records' => 'incident_datetime'];

    public function up(): void
    {
        if (DB::selectOne('SELECT a.id FROM academic_years a LEFT JOIN academic_years b ON a.id < b.id
            AND DATE(a.start_date) <= DATE(b.end_date) AND DATE(a.end_date) >= DATE(b.start_date)
            WHERE b.id IS NOT NULL OR DATE(a.start_date) > DATE(a.end_date) LIMIT 1')) {
            throw new RuntimeException('Perbaiki rentang semester lama yang bertumpuk atau terbalik sebelum migrasi.');
        }
        Schema::create('academic_year_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('academic_year_id')->index();
            $table->unsignedBigInteger('actor_id');
            $table->string('event', 32);
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        $sqlite = DB::getDriverName() === 'sqlite';
        if (! $sqlite) {
            // MySQL cannot lock the triggering table. Serialize range checks on a
            // singleton and use a locking read of the committed range index.
            Schema::create('academic_calendar_lock', fn (Blueprint $t) => $t->integer('id')->primary());
            DB::table('academic_calendar_lock')->insert(['id' => 1]);
            Schema::create('academic_ranges', function (Blueprint $t) {
                $t->foreignId('academic_year_id')->primary()->constrained()->cascadeOnDelete();
                $t->date('start_date');
                $t->date('end_date');
            });
            DB::statement('INSERT INTO academic_ranges SELECT id,start_date,end_date FROM academic_years');
        }
        foreach (['insert', 'update'] as $event) {
            $trigger = "CREATE TRIGGER academic_range_{$event} AFTER {$event} ON academic_years FOR EACH ROW";
            $invalid = 'DATE(NEW.start_date) IS NULL OR DATE(NEW.end_date) IS NULL OR DATE(NEW.start_date) > DATE(NEW.end_date)';
            $overlap = 'DATE(start_date) <= DATE(NEW.end_date) AND DATE(end_date) >= DATE(NEW.start_date)';
            $message = 'Rentang semester tidak valid atau bertumpuk.';
            if ($sqlite) {
                DB::unprepared("{$trigger} WHEN {$invalid} OR EXISTS (SELECT 1 FROM academic_years WHERE id <> NEW.id AND {$overlap})
                    BEGIN SELECT RAISE(ABORT, '{$message}'); END");
            } else {
                DB::unprepared("{$trigger} BEGIN
                    DECLARE guard_id INT;
                    SELECT id INTO guard_id FROM academic_calendar_lock WHERE id=1 FOR UPDATE;
                    IF {$invalid} OR EXISTS (SELECT 1 FROM academic_ranges WHERE academic_year_id <> NEW.id AND {$overlap} FOR UPDATE) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}';
                    END IF;
                    INSERT INTO academic_ranges VALUES (NEW.id,NEW.start_date,NEW.end_date)
                    ON DUPLICATE KEY UPDATE start_date=NEW.start_date,end_date=NEW.end_date;
                END");
            }
        }
        foreach (self::RECORDS as $table => $date) {
            $rangeTrigger = "CREATE TRIGGER {$table}_keep_range BEFORE UPDATE ON academic_years FOR EACH ROW";
            $lock = $sqlite ? '' : ' LOCK IN SHARE MODE';
            $outside = "(DATE(NEW.start_date) > DATE(OLD.start_date) OR DATE(NEW.end_date) < DATE(OLD.end_date))
                AND EXISTS (SELECT 1 FROM {$table} WHERE academic_year_id=OLD.id
                AND DATE({$date}) NOT BETWEEN DATE(NEW.start_date) AND DATE(NEW.end_date){$lock})";
            $rangeError = 'Rentang baru tidak mencakup seluruh transaksi semester.';
            DB::unprepared($sqlite
                ? "{$rangeTrigger} WHEN {$outside} BEGIN SELECT RAISE(ABORT, '{$rangeError}'); END"
                : "{$rangeTrigger} BEGIN IF {$outside} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$rangeError}'; END IF; END");
            $trigger = "CREATE TRIGGER {$table}_keep_period BEFORE UPDATE ON {$table} FOR EACH ROW";
            $condition = 'NEW.academic_year_id <> OLD.academic_year_id';
            $message = 'Semester transaksi tidak dapat diubah.';
            DB::unprepared($sqlite
                ? "{$trigger} WHEN {$condition} BEGIN SELECT RAISE(ABORT, '{$message}'); END"
                : "{$trigger} BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END IF; END");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::RECORDS) as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_keep_range");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_keep_period");
        }
        foreach (['insert', 'update'] as $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS academic_range_{$event}");
        }
        Schema::dropIfExists('academic_ranges');
        Schema::dropIfExists('academic_calendar_lock');
        Schema::dropIfExists('academic_year_events');
    }
};

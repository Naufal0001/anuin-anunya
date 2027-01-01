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
        Schema::create('student_placements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->restrictOnDelete();
            $t->foreignId('class_id')->constrained('classes')->restrictOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->unique(['student_id', 'start_date']);
            $t->index(['class_id', 'start_date', 'end_date']);
        });
        // Only the known class can be inferred from legacy rows.
        $initial = 'INSERT INTO student_placements (student_id,class_id,start_date,end_date)
            SELECT s.id,s.class_id,DATE(y.start_date),DATE(y.end_date) FROM students s
            JOIN classes c ON c.id=s.class_id JOIN academic_years y ON y.id=c.academic_year_id';
        DB::statement($initial);
        $seed = 'INSERT INTO student_placements (student_id,class_id,start_date,end_date)
            SELECT NEW.id,NEW.class_id,DATE(y.start_date),DATE(y.end_date) FROM classes c
            JOIN academic_years y ON y.id=c.academic_year_id WHERE c.id=NEW.class_id';
        $sqlite = DB::getDriverName() === 'sqlite';
        DB::unprepared('CREATE TRIGGER students_first_placement AFTER INSERT ON students FOR EACH ROW '.($sqlite ? "BEGIN {$seed}; END" : $seed));
        $this->guard('students_transfer', 'BEFORE UPDATE ON students',
            'NEW.class_id <> OLD.class_id AND NEW.class_id <> (SELECT class_id FROM student_placements WHERE student_id=OLD.id ORDER BY start_date DESC LIMIT 1)',
            'Gunakan proses pindah kelas untuk menjaga riwayat siswa.');
        $this->guard('classes_keep_year', 'BEFORE UPDATE ON classes',
            'NEW.academic_year_id <> OLD.academic_year_id AND EXISTS (SELECT 1 FROM student_placements WHERE class_id=OLD.id)',
            'Kelas dengan riwayat siswa tidak dapat dialihkan.');
        foreach (self::RECORDS as $table => $column) {
            foreach (['insert', 'update'] as $event) {
                $lock = $sqlite ? '' : ' LOCK IN SHARE MODE';
                $invalid = "NOT EXISTS (SELECT 1 FROM students s JOIN student_placements p ON p.student_id=s.id
                    JOIN classes c ON c.id=p.class_id WHERE s.id=NEW.student_id AND s.status='active'
                    AND c.academic_year_id=NEW.academic_year_id AND DATE(NEW.{$column}) BETWEEN p.start_date AND p.end_date{$lock})";
                $this->guard("{$table}_placement_{$event}", "AFTER {$event} ON {$table}", $invalid, 'Siswa tidak aktif atau tidak memiliki penempatan pada tanggal tersebut.');
            }
        }
    }

    /**
     * @param  literal-string  $name
     * @param  literal-string  $event
     * @param  literal-string  $condition
     * @param  literal-string  $message
     */
    private function guard(string $name, string $event, string $condition, string $message): void
    {
        $sql = "CREATE TRIGGER {$name} {$event} FOR EACH ROW";
        DB::unprepared(DB::getDriverName() === 'sqlite'
            ? "{$sql} WHEN {$condition} BEGIN SELECT RAISE(ABORT, '{$message}'); END"
            : "{$sql} BEGIN IF {$condition} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END IF; END");
    }

    public function down(): void
    {
        foreach (array_keys(self::RECORDS) as $table) {
            foreach (['insert', 'update'] as $event) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_placement_{$event}");
            }
        }
        foreach (['students_first_placement', 'students_transfer', 'classes_keep_year'] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }
        Schema::dropIfExists('student_placements');
    }
};

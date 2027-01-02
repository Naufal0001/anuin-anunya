<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('violation_categories', function (Blueprint $t) {
            $t->dropUnique(['code']);
            $t->boolean('archived')->default(false);
            $t->string('current_code', 30)->virtualAs('CASE WHEN archived = 0 THEN code ELSE NULL END')->unique();
            $t->unsignedInteger('revision')->default(1);
        });
        Schema::table('violation_records', function (Blueprint $t) {
            $t->uuid('submission_id')->nullable()->unique();
            $t->date('incident_date')->virtualAs($this->localDate('incident_datetime'));
        });
        Schema::create('violation_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('violation_record_id')->constrained()->cascadeOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('from_status');
            $t->string('to_status');
            $t->text('action');
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['violation_record_id', 'to_status']);
        });
        $this->guards(true);
    }

    public function down(): void
    {
        if (DB::table('violation_categories')->groupBy('code')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Kode versi lama perlu dibedakan sebelum rollback.');
        }
        $this->guards(false);
        Schema::dropIfExists('violation_actions');
        Schema::table('violation_records', function (Blueprint $t) {
            $t->dropUnique(['submission_id']);
            $t->dropColumn(['submission_id', 'incident_date']);
        });
        Schema::table('violation_categories', function (Blueprint $t) {
            $t->dropUnique(['current_code']);
            $t->dropColumn(['current_code', 'archived', 'revision']);
            $t->unique('code');
        });
    }

    /**
     * @param  literal-string  $column
     * @return literal-string
     */
    private function localDate(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "DATE($column, '+7 hours')" : "DATE(DATE_ADD($column, INTERVAL 7 HOUR))";
    }

    // Portal timestamps are UTC. Calendar and placement boundaries follow WIB.
    private function guards(bool $local): void
    {
        $date = $local ? $this->localDate('NEW.incident_datetime') : 'DATE(NEW.incident_datetime)';
        $day = $local ? 'incident_date' : 'DATE(incident_datetime)';
        $lock = DB::getDriverName() === 'sqlite' ? '' : ' LOCK IN SHARE MODE';
        foreach (['insert', 'update'] as $event) {
            $this->guard("period_$event", "BEFORE $event ON violation_records", "NOT EXISTS (SELECT id FROM academic_years WHERE id=NEW.academic_year_id AND is_active=1 AND $date BETWEEN DATE(start_date) AND DATE(end_date)$lock)", 'Tanggal pencatatan harus berada dalam semester aktif.');
            $this->guard("placement_$event", "AFTER $event ON violation_records", "NOT EXISTS (SELECT 1 FROM students s JOIN student_placements p ON p.student_id=s.id JOIN classes c ON c.id=p.class_id WHERE s.id=NEW.student_id AND s.status='active' AND c.academic_year_id=NEW.academic_year_id AND $date BETWEEN p.start_date AND p.end_date$lock)", 'Siswa tidak aktif atau tidak memiliki penempatan pada tanggal tersebut.');
        }
        $this->guard('keep_range', 'BEFORE UPDATE ON academic_years', "(DATE(NEW.start_date)>DATE(OLD.start_date) OR DATE(NEW.end_date)<DATE(OLD.end_date)) AND EXISTS (SELECT 1 FROM violation_records WHERE academic_year_id=OLD.id AND $day NOT BETWEEN DATE(NEW.start_date) AND DATE(NEW.end_date)$lock)", 'Rentang baru tidak mencakup seluruh transaksi semester.');
    }

    /**
     * @param  literal-string  $name
     * @param  literal-string  $event
     * @param  literal-string  $condition
     * @param  literal-string  $message
     */
    private function guard(string $name, string $event, string $condition, string $message): void
    {
        DB::unprepared("DROP TRIGGER IF EXISTS violation_records_$name");
        $sql = "CREATE TRIGGER violation_records_$name $event FOR EACH ROW";
        DB::unprepared(DB::getDriverName() === 'sqlite' ? "$sql WHEN $condition BEGIN SELECT RAISE(ABORT, '$message'); END" : "$sql BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$message'; END IF; END");
    }
};

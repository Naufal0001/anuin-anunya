<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parent_notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_user_id')->nullable()->change();
            $table->string('failure_reason', 150)->nullable();
            $table->unsignedInteger('attempt')->default(0);
            $table->unique(['tardiness_record_id', 'parent_user_id', 'channel'], 'unique_late_delivery');
            $table->unique(['violation_record_id', 'parent_user_id', 'channel'], 'unique_violation_delivery');
            $table->index(['channel', 'delivery_status', 'id'], 'delivery_monitor');
        });

        $invalid = "(NEW.parent_user_id IS NULL AND NEW.delivery_status <> 'failed')
            OR (NEW.notification_type='tardiness' AND (NEW.violation_record_id IS NOT NULL OR NOT EXISTS
                (SELECT 1 FROM tardiness_records WHERE id=NEW.tardiness_record_id AND student_id=NEW.student_id)))
            OR (NEW.notification_type='violation' AND (NEW.tardiness_record_id IS NOT NULL OR NOT EXISTS
                (SELECT 1 FROM violation_records WHERE id=NEW.violation_record_id AND student_id=NEW.student_id)))";
        foreach (['insert', 'update'] as $event) {
            $sql = "CREATE TRIGGER notification_source_$event BEFORE $event ON parent_notifications FOR EACH ROW";
            $message = 'Referensi kejadian atau penerima tidak valid.';
            DB::unprepared(DB::getDriverName() === 'sqlite'
                ? "$sql WHEN $invalid BEGIN SELECT RAISE(ABORT, '$message'); END"
                : "$sql BEGIN IF $invalid THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '$message'; END IF; END");
        }
    }

    public function down(): void
    {
        if (DB::table('parent_notifications')->whereNull('parent_user_id')->exists()) {
            throw new RuntimeException('Selesaikan pengecualian kontak sebelum rollback.');
        }
        foreach (['insert', 'update'] as $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS notification_source_$event");
        }
        Schema::table('parent_notifications', function (Blueprint $table) {
            $table->dropUnique('unique_late_delivery');
            $table->dropUnique('unique_violation_delivery');
            $table->dropIndex('delivery_monitor');
            $table->dropColumn(['failure_reason', 'attempt']);
            $table->unsignedBigInteger('parent_user_id')->nullable(false)->change();
        });
    }
};

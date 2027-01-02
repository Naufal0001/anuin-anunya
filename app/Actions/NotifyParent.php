<?php

namespace App\Actions;

use App\Jobs\DeliverParentNotification;
use App\Models\ParentNotification;
use App\Models\TardinessRecord;
use App\Models\ViolationRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Throwable;

class NotifyParent
{
    // Called inside the incident transaction, while the student is locked.
    public static function queue(TardinessRecord|ViolationRecord $record): string
    {
        $student = $record->student()->lockForUpdate()->firstOrFail();
        $parent = $student->primaryContact(true);
        $late = $record instanceof TardinessRecord;
        $label = $late ? 'keterlambatan' : 'pelanggaran';
        $date = $late ? $record->incident_date : CarbonImmutable::parse($record->incident_datetime, 'UTC')->setTimezone('Asia/Jakarta');
        $message = $record->parentNotifications()->create([
            'student_id' => $student->id,
            'parent_user_id' => $parent?->id,
            'created_by' => $record->recorded_by,
            'notification_type' => $late ? 'tardiness' : 'violation',
            'channel' => 'in_app',
            'title' => "Pemberitahuan $label",
            'message' => "Terdapat catatan $label pada ".$date->format('d-m-Y').'. Buka riwayat kedisiplinan anak untuk melihat tindak lanjut.',
            'delivery_status' => $parent ? 'queued' : 'failed',
            'failure_reason' => $parent ? null : 'Kontak utama kosong, tidak aktif, atau lebih dari satu.',
            'attempt' => $parent ? 1 : 0,
        ]);
        if (! $parent) {
            return 'Belum dikirim. Minta admin memeriksa wali utama aktif.';
        }
        self::dispatch($message);

        return 'Pemberitahuan masuk antrean portal wali.';
    }

    public static function dispatch(ParentNotification $message): void
    {
        $job = new DeliverParentNotification($message->id, $message->attempt);
        DB::afterCommit(function () use ($job) {
            try {
                Bus::dispatch($job);
            } catch (Throwable $exception) {
                $job->failed($exception);
                report($exception);
            }
        });
    }
}

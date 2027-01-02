<?php

namespace App\Jobs;

use App\Models\ParentNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class DeliverParentNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $id, public int $attempt) {}

    /** @return Builder<ParentNotification> */
    private function pending()
    {
        return ParentNotification::query()->whereKey($this->id)->where('channel', 'in_app')
            ->where('delivery_status', 'queued')->where('attempt', $this->attempt);
    }

    public function handle(): void
    {
        DB::transaction(function () {
            $message = $this->pending()->lockForUpdate()->first();
            if (! $message) {
                return;
            }
            $student = $message->student()->lockForUpdate()->firstOrFail();
            $parent = $student->primaryContact(true);
            if (! $parent || $parent->id !== $message->parent_user_id) {
                $message->update(['delivery_status' => 'failed', 'failure_reason' => 'Kontak utama berubah atau tidak lagi valid.']);

                return;
            }
            $message->update(['delivery_status' => 'sent', 'sent_at' => now()]);
        }, 3);
    }

    public function failed(?Throwable $exception): void
    {
        $this->pending()->update(['delivery_status' => 'failed', 'failure_reason' => 'Pemrosesan antrean gagal. Periksa layanan antrean.']);
    }
}

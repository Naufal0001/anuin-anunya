<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SecurityAudit
{
    // Only record identifiers and a coarse client category, never request payloads.
    public static function record(string $event, ?User $user, ?User $actor = null, string $outcome = 'success'): void
    {
        $web = request()->hasSession() && request()->route() !== null;
        $agent = request()->userAgent() ?? '';
        $device = match (true) {
            ! $web => 'console',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'unknown',
        };
        DB::table('security_events')->insert([
            'event' => $event, 'outcome' => $outcome,
            'actor_id' => $actor?->id, 'user_id' => $user?->id,
            'ip_address' => $web ? request()->ip() : null,
            'device' => $device, 'created_at' => now(),
        ]);
    }
}

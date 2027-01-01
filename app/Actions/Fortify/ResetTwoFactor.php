<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\SecurityAudit;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

class ResetTwoFactor
{
    /** The caller locks the target and checks authorization inside a transaction. */
    public function __invoke(User $account, ?User $actor): void
    {
        $account->must_setup_two_factor = $account->role?->code === 'admin';
        app(DisableTwoFactorAuthentication::class)($account);
        $account->revokeSessionsAndTokens();
        SecurityAudit::record('two_factor.reset', $account, $actor);
        DB::table('access_logs')->insert([
            'actor_id' => $actor?->id,
            'user_id' => $account->id,
            'previous' => json_encode(['two_factor_enabled' => true]),
            'current_access' => json_encode([
                'event' => $actor ? 'accounts.two-factor.reset' : 'school:reset-admin-2fa',
                'two_factor_enabled' => false,
                'must_setup_two_factor' => $account->must_setup_two_factor,
            ]),
        ]);
    }
}

<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::middleware(['auth'])->group(function () {
    Route::get('session/status', fn () => response()->json([
        'remaining' => max(0, session('school.last_activity') + request()->user()->idleSeconds() - now()->getTimestamp()),
    ])->header('Cache-Control', 'no-store'))->name('session.status');
    Route::post('session/continue', fn () => response()->json(['remaining' => request()->user()->idleSeconds()]))->name('session.continue');
    Route::get('setup-two-factor', [SecurityController::class, 'setupTwoFactor'])
        ->middleware(RequirePassword::class)->name('two-factor.setup');
    Route::put('settings/password', [SecurityController::class, 'update'])->middleware('throttle:6,1')->name('user-password.update');
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->middleware('throttle:6,1')->name('profile.update');
});

Route::middleware(Features::enabled(Features::emailVerification()) ? ['auth', 'verified'] : ['auth'])->group(function () {

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

if (Features::canManagePasskeys()) {
    Route::get('.well-known/passkey-endpoints', function () {
        return response()->json([
            'enroll' => route('security.edit'),
            'manage' => route('security.edit'),
        ]);
    })->name('well-known.passkeys');
}

<?php

namespace App\Providers;

use App\Models\User;
use App\PasswordPolicy;
use App\SchoolAccess;
use App\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Features;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        Gate::define('manage-academic-years', fn (User $user) => SchoolAccess::role($user) === 'admin');
        Gate::define('manage-students', fn (User $user) => SchoolAccess::role($user) === 'admin');
        Gate::define('manage-devices', fn (User $user) => SchoolAccess::role($user) === 'admin');
        Gate::define('manage-accounts', fn (User $user) => SchoolAccess::role($user) === 'admin');
        Gate::define('school-dashboard', SchoolAccess::dashboard(...));
        Gate::define('family-portal', fn (User $user) => SchoolAccess::role($user) === 'orang_tua');
        Gate::define('class-action', fn (User $user, int $classId, string $action) => (SchoolAccess::role($user) === 'admin' && in_array($action, ['view', 'history', 'reports'], true)) || SchoolAccess::scope($user)->where('p.class_id', $classId)->where('p.action', $action)->exists());
        Event::listen(Failed::class, function (Failed $event) {
            $email = $event->credentials['email'] ?? null;
            $user = is_string($email) ? User::where('email', $email)->first() : null;
            SecurityAudit::record('login', $user, null, 'failed');
        });
        Event::listen(Logout::class, function (Logout $event) {
            if ($event->user instanceof User) {
                SecurityAudit::record('logout', $event->user, $event->user);
            }
        });
        Event::listen(TwoFactorAuthenticationFailed::class, fn ($event) => SecurityAudit::record('two_factor.challenge', $event->user, null, 'failed'));
        Event::listen(RecoveryCodesGenerated::class, fn ($event) => SecurityAudit::record('two_factor.codes_generated', $event->user, $event->user));
        Event::listen(TwoFactorAuthenticationDisabled::class, function (TwoFactorAuthenticationDisabled $event) {
            if (request()->routeIs('two-factor.disable')) {
                SecurityAudit::record('two_factor.disabled', $event->user, $event->user);
            }
        });
        Event::listen(TwoFactorAuthenticationConfirmed::class, function (TwoFactorAuthenticationConfirmed $event) {
            SecurityAudit::record('two_factor.enabled', $event->user, $event->user);
            if (session()->pull('school.enrolling') === $event->user->id) {
                $event->user->forceFill(['last_login_at' => now()])->save();
                SecurityAudit::record('login', $event->user, $event->user);
            }
            if ($event->user->must_setup_two_factor) {
                $event->user->must_setup_two_factor = false;
                $event->user->save();
            }
        });
        Event::listen(Login::class, function (Login $event) {
            $user = $event->user;
            if (! $user instanceof User || ! $user->is_active || ! request()->hasSession()) {
                return;
            }
            session()->put('school.last_activity', now()->getTimestamp());
            if ($user->requiresTwoFactorSetup()) {
                session()->put('school.enrolling', $user->id);
                SecurityAudit::record('login', $user, $user, 'pending_2fa');
            } else {
                SecurityAudit::record('login', $user, $user);
                $user->forceFill(['last_login_at' => now()])->save();
            }
            if (! request()->routeIs('login.store', 'two-factor.login.store', 'passkey.login')) {
                return;
            }
            $target = route(SchoolAccess::destination($user));
            $intended = session()->get('url.intended');
            if ($intended === route('accounts.index') && $user->can('manage-accounts')) {
                $target = $intended;
            }
            if (Features::enabled(Features::emailVerification())) {
                $verification = route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]);
                if (is_string($intended) && str_starts_with($intended, $verification.'?') && Request::create($intended)->hasValidSignature()) {
                    $target = $intended;
                }
            }
            if (is_string($intended) && preg_match('~/classes/([0-9]+)/students$~D', $intended, $match) && $intended === route('classes.students', $match[1]) && $user->can('class-action', [(int) $match[1], 'view'])) {
                $target = $intended;
            }
            session()->put('url.intended', $target);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn () => PasswordPolicy::strength(null));
    }
}

<?php

namespace App\Providers;

use App\Models\User;
use App\SchoolAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        Gate::define('manage-accounts', fn (User $user) => SchoolAccess::role($user) === 'admin');
        Gate::define('school-dashboard', SchoolAccess::dashboard(...));
        Gate::define('family-portal', fn (User $user) => SchoolAccess::role($user) === 'orang_tua');
        Gate::define('class-action', fn (User $user, int $classId, string $action) => (SchoolAccess::role($user) === 'admin' && in_array($action, ['view', 'history', 'reports'], true)) || SchoolAccess::scope($user)->where('p.class_id', $classId)->where('p.action', $action)->exists());
        Event::listen(Login::class, function (Login $event) {
            $user = $event->user;
            if (! $user instanceof User || ! $user->is_active || ! request()->hasSession()) {
                return;
            }
            $user->forceFill(['last_login_at' => now()])->save();
            if (! request()->routeIs('login.store', 'two-factor.login.store', 'passkey.login')) {
                return;
            }
            $target = route(SchoolAccess::destination($user));
            $intended = session()->get('url.intended');
            if ($intended === route('accounts.index') && $user->can('manage-accounts')) {
                $target = $intended;
            }
            $verification = route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]);
            if (is_string($intended) && str_starts_with($intended, $verification.'?') && Request::create($intended)->hasValidSignature()) {
                $target = $intended;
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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

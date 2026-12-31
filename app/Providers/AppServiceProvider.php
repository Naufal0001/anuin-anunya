<?php

namespace App\Providers;

use App\Models\User;
use App\SchoolAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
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

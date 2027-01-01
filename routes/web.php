<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\PermissionTemplateController;
use App\Models\SchoolClass;
use App\SchoolAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', fn (Request $request) => $request->user() ? to_route(SchoolAccess::destination($request->user())) : Inertia::render('welcome'))->name('home');

Route::middleware(Features::enabled(Features::emailVerification()) ? ['auth', 'verified'] : ['auth'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        $user = $request->user();
        if ($user->can('family-portal')) {
            return to_route('portal');
        }
        if ($request->boolean('verified') && ! $user->can('school-dashboard')) {
            return to_route('unassigned');
        }
        Gate::authorize('school-dashboard');

        return Inertia::render('dashboard', ['tasks' => $user->can('manage-accounts') ? [] : SchoolAccess::scope($user)->orderBy('c.name')->get(['p.class_id', 'c.name', 'p.action']), 'actions' => SchoolAccess::ACTIONS]);
    })->name('dashboard');
    Route::get('classes/{schoolClass}/students', function (SchoolClass $schoolClass) {
        Gate::authorize('class-action', [$schoolClass->id, 'view']);

        return Inertia::render('roster', ['name' => $schoolClass->name, 'students' => $schoolClass->students()->where('status', 'active')->orderBy('full_name')->pluck('full_name')]);
    })->name('classes.students');
    Route::get('portal', fn (Request $request) => Inertia::render('portal', ['childrenNames' => $request->user()->students()->orderBy('full_name')->pluck('full_name')]))->middleware('can:family-portal')->name('portal');
    Route::inertia('unassigned', 'unassigned')->name('unassigned');
    Route::middleware('can:manage-accounts')->group(function () {
        Route::get('permission-templates', [PermissionTemplateController::class, 'index'])->name('permission-templates.index');
        Route::put('permission-templates/{type}', [PermissionTemplateController::class, 'update'])->middleware('throttle:10,1')->name('permission-templates.update');
        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('accounts', [AccountController::class, 'save'])->middleware('throttle:10,1')->name('accounts.store');
        Route::delete('accounts/{user}/two-factor', [AccountController::class, 'resetTwoFactor'])->middleware('throttle:5,1')->name('accounts.two-factor.reset');
        Route::put('accounts/{user}/password', [AccountController::class, 'resetPassword'])->middleware('throttle:10,1')->name('accounts.password');
        Route::put('accounts/{user}', [AccountController::class, 'save'])->middleware('throttle:10,1')->name('accounts.update');
    });
});
require __DIR__.'/settings.php';

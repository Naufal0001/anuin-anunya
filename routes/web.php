<?php

use App\Http\Controllers\AccountController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::middleware('can:manage-accounts')->group(function () {
        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('accounts', [AccountController::class, 'save'])->name('accounts.store');
        Route::put('accounts/{user}', [AccountController::class, 'save'])->name('accounts.update');
    });
});

require __DIR__.'/settings.php';

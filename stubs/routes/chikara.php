<?php

use Chikara\Http\Controllers\AccountController;
use Chikara\Http\Controllers\DashboardController;
use Chikara\Http\Controllers\PasswordController;
use Chikara\Http\Controllers\SessionController;
use Chikara\Http\Middleware\Authenticate;
use Chikara\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', SetLocale::class])
    ->prefix((string) config('chikara.prefix'))
    ->group(function (): void {
        Route::middleware('guest')->group(function (): void {
            Route::get('login', [SessionController::class, 'create'])->name('login');
            Route::post('login', [SessionController::class, 'store'])->name('chikara.login.store');
            Route::get('password/forgot', [PasswordController::class, 'request'])->name('password.request');
            Route::post('password/forgot', [PasswordController::class, 'email'])->name('password.email');
            Route::get('password/reset/{token}', [PasswordController::class, 'reset'])->name('password.reset');
            Route::post('password/reset', [PasswordController::class, 'update'])->name('password.update');
        });

        Route::middleware(Authenticate::class)->group(function (): void {
            Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
            Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
            Route::get('account', [AccountController::class, 'edit'])->name('chikara.account');
            Route::put('account', [AccountController::class, 'update'])->name('chikara.account.update');
        });
    });

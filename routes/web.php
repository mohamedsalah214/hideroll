<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => 'ok')->name('photos');
Route::get('/login', fn () => 'login')->name('login');

/*
| JSON API for the browser app. It runs in the web group (session cookie and
| CSRF token), because the only client is this app's own JavaScript.
*/
Route::prefix('api')->name('api.')->group(function () {
    Route::middleware('throttle:30,1')->group(function () {
        Route::post('/auth/params', [AuthController::class, 'params'])->name('auth.params');
        Route::post('/auth/signup', [AuthController::class, 'signup'])->middleware('guest')->name('auth.signup');
        Route::post('/auth/login', [AuthController::class, 'login'])->middleware('guest')->name('auth.login');
        Route::post('/auth/recovery-params', [AuthController::class, 'recoveryParams'])->name('auth.recovery-params');
        Route::post('/auth/recover', [AuthController::class, 'recover'])->name('auth.recover');
    });

    Route::middleware('auth')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/account/keys', [AuthController::class, 'keys'])->name('account.keys');
        Route::post('/account/password', [AuthController::class, 'changePassword'])->name('account.password');
    });
});

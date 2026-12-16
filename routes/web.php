<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AuthenticatorController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\PublicAlbumController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PageController;
use App\Http\Middleware\EnsureAdmin;
use App\Livewire\Admin\Users;
use Illuminate\Support\Facades\Route;

Route::get('/locale/{locale}', LocaleController::class)->name('locale');
Route::get('/manifest.webmanifest', fn () => response(view('manifest'), 200, ['Content-Type' => 'application/manifest+json']))->name('manifest');

// Shared albums: the key is in the link's #fragment and never reaches the server.
Route::view('/s/{token}', 'share.show')->name('share');
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/api/public/{token}', [PublicAlbumController::class, 'show'])->name('api.public.show');
    Route::get('/api/public/{token}/items/{item}/thumbnail', [PublicAlbumController::class, 'thumbnail'])->whereNumber('item')->name('api.public.thumbnail');
    Route::get('/api/public/{token}/items/{item}/content', [PublicAlbumController::class, 'content'])->whereNumber('item')->name('api.public.content');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [PageController::class, 'login'])->name('login');
    Route::get('/signup', [PageController::class, 'signup'])->name('signup');
    Route::get('/recover', [PageController::class, 'recover'])->name('recover');
});

Route::middleware('auth')->group(function () {
    Route::get('/', [PageController::class, 'photos'])->name('photos');
    Route::get('/favorites', [PageController::class, 'favorites'])->name('favorites');
    Route::get('/trash', [PageController::class, 'trash'])->name('trash');
    Route::get('/albums/{album}', [PageController::class, 'album'])->whereNumber('album')->name('albums.show');
    Route::view('/albums', 'albums.index')->name('albums');
    Route::view('/map', 'map.index')->name('map');
    Route::view('/codes', 'codes.index')->name('codes');
    Route::view('/settings', 'settings.index')->name('settings');
    Route::get('/admin/users', Users::class)->middleware(EnsureAdmin::class)->name('admin.users');
});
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
        Route::post('/account/delete', [AuthController::class, 'deleteAccount'])->name('account.delete');

        Route::get('/sync', SyncController::class)->name('sync');

        Route::post('/collections', [CollectionController::class, 'store'])->name('collections.store');
        Route::patch('/collections/{collection}', [CollectionController::class, 'rename'])->name('collections.rename');
        Route::delete('/collections/{collection}', [CollectionController::class, 'destroy'])->name('collections.destroy');
        Route::post('/collections/{collection}/items', [CollectionController::class, 'addItems'])->name('collections.items.add');
        Route::delete('/collections/{collection}/items', [CollectionController::class, 'removeItems'])->name('collections.items.remove');
        Route::post('/collections/{collection}/share', [CollectionController::class, 'share'])->name('collections.share');
        Route::delete('/collections/{collection}/share', [CollectionController::class, 'unshare'])->name('collections.unshare');

        Route::post('/items', [ItemController::class, 'store'])->name('items.store');
        Route::put('/items/{item}/parts/{index}', [ItemController::class, 'part'])->whereNumber('index')->name('items.part');
        Route::put('/items/{item}/thumbnail', [ItemController::class, 'thumbnail'])->name('items.thumbnail.upload');
        Route::post('/items/{item}/finalize', [ItemController::class, 'finalize'])->name('items.finalize');
        Route::get('/items/{item}/content', [ItemController::class, 'content'])->name('items.content');
        Route::get('/items/{item}/thumbnail', [ItemController::class, 'thumb'])->name('items.thumbnail');
        Route::post('/items/favorite', [ItemController::class, 'favorite'])->name('items.favorite');
        Route::post('/items/trash', [ItemController::class, 'trash'])->name('items.trash');
        Route::post('/items/restore', [ItemController::class, 'restore'])->name('items.restore');
        Route::post('/items/delete', [ItemController::class, 'destroy'])->name('items.destroy');
        Route::post('/trash/empty', [ItemController::class, 'emptyTrash'])->name('trash.empty');

        Route::get('/authenticator', [AuthenticatorController::class, 'index'])->name('authenticator.index');
        Route::post('/authenticator/key', [AuthenticatorController::class, 'storeKey'])->name('authenticator.key');
        Route::post('/authenticator/entries', [AuthenticatorController::class, 'store'])->name('authenticator.store');
        Route::put('/authenticator/entries/{entry}', [AuthenticatorController::class, 'update'])->name('authenticator.update');
        Route::delete('/authenticator/entries/{entry}', [AuthenticatorController::class, 'destroy'])->name('authenticator.destroy');
    });
});

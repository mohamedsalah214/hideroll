<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => 'ok')->name('photos');
Route::get('/login', fn () => 'login')->name('login');

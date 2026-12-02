<?php

use App\Http\Controllers\MediaDerivativeController;
use Illuminate\Support\Facades\Route;

Route::get('/media/{media}/{size}/{filename}', MediaDerivativeController::class)
    ->middleware('throttle:media-derivatives')
    ->name('media.derivative');

Route::get('/', function () {
    return view('welcome');
});

Route::redirect('/login', '/admin/login')->name('login');

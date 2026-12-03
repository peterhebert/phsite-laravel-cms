<?php

use App\Http\Controllers\FeedController;
use App\Http\Controllers\MediaDerivativeController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TagController;
use Illuminate\Support\Facades\Route;

Route::get('/media/{media}/{size}/{filename}', MediaDerivativeController::class)
    ->middleware('throttle:media-derivatives')
    ->name('media.derivative');

Route::get('/', function () {
    return view('welcome');
});

// Public feed routes
Route::get('/feed/rss', [FeedController::class, 'rss'])->name('feed.rss')->middleware('throttle:feeds');
Route::get('/feed/atom', [FeedController::class, 'atom'])->name('feed.atom')->middleware('throttle:feeds');

Route::get('/feed/rss/{locale}', [FeedController::class, 'rss'])->where('locale', '[a-z]{2}')->middleware('throttle:feeds');
Route::get('/feed/atom/{locale}', [FeedController::class, 'atom'])->where('locale', '[a-z]{2}')->middleware('throttle:feeds');

Route::get('/feed/rss/{locale}/{index}', [FeedController::class, 'rss'])
    ->middleware('throttle:feeds')
    ->where('locale', '[a-z]{2}')
    ->where('index', '\d+');
Route::get('/feed/atom/{locale}/{index}', [FeedController::class, 'atom'])
    ->middleware('throttle:feeds')
    ->where('locale', '[a-z]{2}')
    ->where('index', '\d+');

// Public search routes
Route::get('/search', [SearchController::class, 'index'])->name('search')->middleware('throttle:search');
Route::get('/{locale}/search', [SearchController::class, 'index'])
    ->where('locale', '[a-z]{2}')
    ->middleware('throttle:search');

// Public tag routes
Route::get('/tag/{slug}', [TagController::class, 'index'])->name('tag.index');
Route::get('/{locale}/tag/{slug}', [TagController::class, 'index'])
    ->where('locale', '[a-z]{2}');

// Login redirect
Route::redirect('/login', '/admin/login')->name('login');

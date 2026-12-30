<?php

use App\Http\Controllers\FaviconController;
use App\Http\Controllers\GiteaController;
use App\Http\Controllers\ImageController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'favicon')->name('favicon.index');
Route::post('/favicon', [FaviconController::class, 'store'])->name('favicon.store')->middleware('throttle:20,1,favicon');

Route::get('/images/{tool}', [ImageController::class, 'show'])
    ->whereIn('tool', ['png-to-webp', 'jpg-to-webp', 'compress-images'])->name('images.show');
Route::post('/images/{tool}', [ImageController::class, 'store'])
    ->whereIn('tool', ['png-to-webp', 'jpg-to-webp', 'compress-images'])->name('images.store')->middleware('throttle:60,1,images');

Route::get('/gitea', [GiteaController::class, 'show'])->name('gitea.show');
Route::post('/gitea/index', [GiteaController::class, 'index'])->name('gitea.index')->middleware('throttle:60,1,gitea-index');
Route::post('/gitea/repositories', [GiteaController::class, 'repositories'])->name('gitea.repositories')->middleware('throttle:60,1,gitea-list');
Route::post('/gitea/inspect', [GiteaController::class, 'inspect'])->name('gitea.inspect')->middleware('throttle:300,1,gitea-inspect');

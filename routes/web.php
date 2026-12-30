<?php

use App\Http\Controllers\FaviconController;
use App\Http\Controllers\GiteaAccessController;
use App\Http\Controllers\GiteaController;
use App\Http\Controllers\ImageController;
use App\Http\Middleware\EnsureGiteaAccess;
use Illuminate\Support\Facades\Route;

Route::view('/', 'favicon')->name('favicon.index');
Route::post('/favicon', [FaviconController::class, 'store'])->name('favicon.store')->middleware('throttle:20,1,favicon');

Route::get('/images/{tool}', [ImageController::class, 'show'])
    ->whereIn('tool', ['png-to-webp', 'jpg-to-webp', 'compress-images'])->name('images.show');
Route::post('/images/{tool}', [ImageController::class, 'store'])
    ->whereIn('tool', ['png-to-webp', 'jpg-to-webp', 'compress-images'])->name('images.store')->middleware('throttle:60,1,images');

Route::get('/gitea/login', [GiteaAccessController::class, 'show'])->name('gitea.login');
Route::post('/gitea/login', [GiteaAccessController::class, 'store'])->name('gitea.login.store')->middleware('throttle:5,1,gitea-login');

Route::middleware(EnsureGiteaAccess::class.':index')->group(function () {
    Route::get('/gitea', [GiteaController::class, 'show'])->name('gitea.show');
    Route::post('/gitea/index', [GiteaController::class, 'index'])->name('gitea.index')->middleware('throttle:60,1,gitea-index');
});

Route::middleware(EnsureGiteaAccess::class)->group(function () {
    Route::post('/gitea/repositories', [GiteaController::class, 'repositories'])->name('gitea.repositories')->middleware('throttle:60,1,gitea-list');
    Route::post('/gitea/inspect', [GiteaController::class, 'inspect'])->name('gitea.inspect')->middleware('throttle:300,1,gitea-inspect');
    Route::post('/gitea/logout', [GiteaAccessController::class, 'destroy'])->name('gitea.logout');
});

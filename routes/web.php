<?php

use App\Http\Controllers\FaviconController;
use App\Http\Controllers\ImageController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'favicon')->name('favicon.index');
Route::post('/favicon', [FaviconController::class, 'store'])->name('favicon.store')->middleware('throttle:20,1,favicon');

Route::get('/images/{tool}', [ImageController::class, 'show'])
    ->whereIn('tool', ['png-to-webp', 'jpg-to-webp', 'compress-images'])->name('images.show');
Route::post('/images/{tool}', [ImageController::class, 'store'])
    ->whereIn('tool', ['png-to-webp', 'jpg-to-webp', 'compress-images'])->name('images.store')->middleware('throttle:60,1,images');

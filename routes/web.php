<?php

use App\Http\Controllers\DownloadController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/unduhan', [HomeController::class, 'downloads'])->name('downloads.index');

// API internal (dipakai oleh front-end)
Route::post('/api/info', [DownloadController::class, 'info'])->name('api.info');
Route::post('/api/downloads', [DownloadController::class, 'store'])->name('downloads.store');
Route::get('/api/downloads/feed', [DownloadController::class, 'feed'])->name('downloads.feed');
Route::get('/api/downloads/{download}/status', [DownloadController::class, 'status'])->name('downloads.status');
Route::get('/downloads/{download}/file', [DownloadController::class, 'file'])->name('downloads.file');
Route::delete('/downloads/{download}', [DownloadController::class, 'destroy'])->name('downloads.destroy');

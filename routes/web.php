<?php

use Illuminate\Support\Facades\Route;
use Yveskhalil556\Updater\Http\Controllers\UpdaterController;

// Page and actions: behind the app's middleware (login) and the gate.
Route::get('/', [UpdaterController::class, 'index'])->name('index');
Route::post('check', [UpdaterController::class, 'check'])->name('check');
Route::post('upload', [UpdaterController::class, 'upload'])->name('upload');
Route::post('start', [UpdaterController::class, 'start'])->name('start');
Route::post('cancel', [UpdaterController::class, 'cancel'])->name('cancel');

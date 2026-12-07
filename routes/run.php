<?php

use Illuminate\Support\Facades\Route;
use Yveskhalil556\Updater\Http\Controllers\UpdaterController;

// Running an update: no session/CSRF, authenticated by the update's one-time token.
Route::post('steps/{step}', [UpdaterController::class, 'step'])->name('step');
Route::post('rollback', [UpdaterController::class, 'rollback'])->name('rollback');

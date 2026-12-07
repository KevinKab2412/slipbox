<?php

use App\Http\Controllers\ShortcutClipController;
use App\Http\Middleware\AuthenticateShortcut;
use Illuminate\Support\Facades\Route;

Route::post('shortcuts/save', ShortcutClipController::class)
    ->middleware(['throttle:30,1', AuthenticateShortcut::class])
    ->name('shortcuts.save');

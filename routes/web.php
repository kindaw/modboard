<?php

use Illuminate\Support\Facades\Route;
use Kindaw\Modboard\Http\Controllers\PackController;

// Public player pack link: no panel login, the secret token in the URL is the access (docs/scope.md section 10).
// No session middleware, so nothing sets a cookie. packwiz fetches one file per mod, hence the generous limit.
Route::middleware('throttle:600,1')->prefix('modboard/p/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
    Route::get('pack.toml', [PackController::class, 'file'])->defaults('path', 'pack.toml')->name('modboard.pack');
    Route::get('pack.zip', [PackController::class, 'zip'])->middleware('throttle:10,1,zip')->name('modboard.pack.zip');
    Route::get('{path}', [PackController::class, 'file'])
        ->where('path', 'index\.toml|mods/[A-Za-z0-9._-]+\.pw\.toml')
        ->name('modboard.pack.file');
});

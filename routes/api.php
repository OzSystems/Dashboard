<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Middleware\AuthenticateSite;
use Illuminate\Support\Facades\Route;

// For our own sites only. Read only: nothing here can change an account.
Route::prefix('v1')->middleware('throttle:120,1,site-api')->group(function () {
    Route::get('/me', [AccountController::class, 'me'])->middleware(AuthenticateSite::class.':user');
    Route::get('/accounts', [AccountController::class, 'index'])->middleware(AuthenticateSite::class.':site');
});

<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Middleware\AuthenticateSite;
use Illuminate\Support\Facades\Route;

// For our own sites only. Read only, but for the few settings a site has its own page for
// (ozsystems.site_editable_settings).
Route::prefix('v1')->middleware('throttle:120,1,site-api')->group(function () {
    Route::get('/me', [AccountController::class, 'me'])->middleware(AuthenticateSite::class.':user');
    Route::get('/accounts', [AccountController::class, 'index'])->middleware(AuthenticateSite::class.':site');
    Route::patch('/accounts/{cid}/settings', [AccountController::class, 'updateSettings'])
        ->whereNumber('cid')->middleware(AuthenticateSite::class.':site');
});

<?php

use App\Http\Controllers\Admin\EmailController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SiteController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DiscordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Middleware\RequirePkce;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\AuthorizationController;

Route::view('/', 'home', ['projects' => config('ozsystems.projects')])->name('home');

Route::view('/policy/privacy', 'privacy-policy')->name('privacy.policy');

// Authentication - VATSIM Connect, or Discord for members who have linked it
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');

    Route::prefix('auth')->group(function () {
        Route::get('/connect/login', [AuthController::class, 'connectLogin'])->name('auth.connect.login');
        Route::get('/connect/validate', [AuthController::class, 'validateConnectLogin'])->name('auth.connect.validate');
        Route::get('/discord/login', [AuthController::class, 'discordLogin'])->name('auth.discord.login');
        Route::get('/discord/callback', [AuthController::class, 'discordCallback'])->name('auth.discord.callback');
    });
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::post('/logout/everywhere', [AuthController::class, 'logoutEverywhere'])->middleware('auth')->name('logout.everywhere');

// Signing in to our other sites (OAuth2)
Route::get('/oauth/authorize', [AuthorizationController::class, 'authorize'])
    ->middleware(['throttle:60,1,oauth-authorize', RequirePkce::class])->name('oauth.authorize');
Route::post('/oauth/token', [AccessTokenController::class, 'issueToken'])
    ->withoutMiddleware('web')->middleware('throttle:120,1,oauth-token')->name('oauth.token');

// The signed-in member's own profile
Route::prefix('profile')->middleware('auth')->group(function () {
    Route::get('/', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/discord/link', [DiscordController::class, 'link'])->name('profile.discord.link');
    Route::get('/discord/join', [DiscordController::class, 'join'])->name('profile.discord.join');
    Route::get('/discord/callback', [DiscordController::class, 'callback'])->name('profile.discord.callback');
    Route::post('/discord/unlink', [DiscordController::class, 'unlink'])->name('profile.discord.unlink');
});

// From the link in an email. Mail apps can unsubscribe by themselves, so the signature stands in for the CSRF token
Route::prefix('email/unsubscribe/{user}')->middleware('signed')->group(function () {
    Route::get('/', [UnsubscribeController::class, 'show'])->name('email.unsubscribe');
    Route::post('/', [UnsubscribeController::class, 'store'])->withoutMiddleware(PreventRequestForgery::class);
});

// Administration
Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->middleware('can:view users')->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->middleware('can:view user data')->name('users.show');

    Route::middleware('can:edit user data')->group(function () {
        Route::post('/users/{user}/roles', [UserController::class, 'assignRole'])->name('users.roles.assign');
        Route::delete('/users/{user}/roles/{role}', [UserController::class, 'removeRole'])->name('users.roles.remove');
    });

    Route::middleware('can:suspend users')->group(function () {
        Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
        Route::post('/users/{user}/unsuspend', [UserController::class, 'unsuspend'])->name('users.unsuspend');
    });

    Route::middleware('can:send emails')->group(function () {
        Route::resource('emails', EmailController::class)->except('show');
        Route::get('/emails/{email}/preview', [EmailController::class, 'preview'])->name('emails.preview');
        Route::post('/emails/{email}/test', [EmailController::class, 'test'])->middleware('throttle:10,1,email-test')->name('emails.test');
        Route::post('/emails/{email}/send', [EmailController::class, 'send'])->name('emails.send');
    });

    Route::resource('sites', SiteController::class)->except('show', 'destroy')->middleware('can:manage sites');
    Route::post('/sites/{site}/secret', [SiteController::class, 'newSecret'])->middleware('can:manage sites')->name('sites.secret');

    Route::put('/roles/order', [RoleController::class, 'order'])->middleware('can:manage roles')->name('roles.order');
    Route::resource('roles', RoleController::class)->except('show')->middleware('can:manage roles');
});

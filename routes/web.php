<?php

use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SiteController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DiscordController;
use App\Http\Controllers\ProfileController;
use App\Http\Middleware\RequirePkce;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\AuthorizationController;

Route::view('/', 'home', ['projects' => config('ozsystems.projects')])->name('home');

Route::view('/policy/privacy', 'privacy-policy')->name('privacy.policy');

Route::view('/wrapped', 'wrapped', ['projects' => config('ozsystems.projects')])->name('wrapped');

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

Route::post('/welcome', [ProfileController::class, 'welcomed'])->middleware('auth')->name('welcome.understood');

// The signed-in member's own profile
Route::prefix('profile')->middleware('auth')->group(function () {
    Route::get('/', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/discord/link', [DiscordController::class, 'link'])->name('profile.discord.link');
    Route::get('/discord/refresh', [DiscordController::class, 'refresh'])->name('profile.discord.refresh');
    Route::get('/discord/join', [DiscordController::class, 'join'])->name('profile.discord.join');
    Route::get('/discord/callback', [DiscordController::class, 'callback'])->name('profile.discord.callback');
    Route::post('/discord/unlink', [DiscordController::class, 'unlink'])->name('profile.discord.unlink');
});

// Administration
Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->middleware('can:view users')->name('users.index');
    Route::get('/users/emails', [UserController::class, 'emails'])->middleware('throttle:10,1,copy-emails')->name('users.emails');
    Route::get('/users/{user}', [UserController::class, 'show'])->middleware('can:view user data')->name('users.show');

    Route::middleware('can:edit user data')->group(function () {
        Route::post('/users/{user}/roles', [UserController::class, 'assignRole'])->name('users.roles.assign');
        Route::delete('/users/{user}/roles/{role}', [UserController::class, 'removeRole'])->name('users.roles.remove');
    });

    Route::middleware('can:suspend users')->group(function () {
        Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
        Route::post('/users/{user}/unsuspend', [UserController::class, 'unsuspend'])->name('users.unsuspend');
    });

    Route::resource('sites', SiteController::class)->except('show', 'destroy')->middleware('can:manage sites');
    Route::post('/sites/{site}/secret', [SiteController::class, 'newSecret'])->middleware('can:manage sites')->name('sites.secret');

    Route::put('/roles/order', [RoleController::class, 'order'])->middleware('can:manage roles')->name('roles.order');
    Route::resource('roles', RoleController::class)->except('show')->middleware('can:manage roles');
});

<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DiscordController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home', ['projects' => config('ozsystems.projects')])->name('home');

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

// The signed-in member's own profile
Route::prefix('profile')->middleware('auth')->group(function () {
    Route::get('/', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/discord/link', [DiscordController::class, 'link'])->name('profile.discord.link');
    Route::get('/discord/join', [DiscordController::class, 'join'])->name('profile.discord.join');
    Route::get('/discord/callback', [DiscordController::class, 'callback'])->name('profile.discord.callback');
    Route::post('/discord/unlink', [DiscordController::class, 'unlink'])->name('profile.discord.unlink');
});

<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\KontaktController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', LoginController::class)
    ->middleware('throttle:5,1')
    ->name('login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', fn (Request $request) => new UserResource($request->user()))->name('user');
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::get('/kontakte', [KontaktController::class, 'index'])->name('kontakte.index');
    Route::get('/kontakte/naechste-nummer', [KontaktController::class, 'naechsteNummer'])->name('kontakte.naechste-nummer');
    Route::post('/kontakte', [KontaktController::class, 'store'])->name('kontakte.store');
});

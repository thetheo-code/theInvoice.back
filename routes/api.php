<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\KontaktController;
use App\Http\Controllers\RechnungController;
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
    Route::put('/kontakte/{id}/mail-text', [KontaktController::class, 'mailText'])->whereNumber('id')->name('kontakte.mail-text');
    Route::get('/ausgangsrechnungen', [RechnungController::class, 'ausgang'])->name('ausgangsrechnungen.index');
    Route::get('/ausgangsrechnungen/vorgaben', [RechnungController::class, 'vorgaben'])->name('ausgangsrechnungen.vorgaben');
    Route::post('/ausgangsrechnungen', [RechnungController::class, 'store'])->name('ausgangsrechnungen.store');
    Route::get('/ausgangsrechnungen/{id}', [RechnungController::class, 'show'])->whereNumber('id')->name('ausgangsrechnungen.show');
    Route::get('/ausgangsrechnungen/{id}/pdf', [RechnungController::class, 'pdf'])->whereNumber('id')->name('ausgangsrechnungen.pdf');
    Route::get('/eingangsrechnungen', [RechnungController::class, 'eingang'])->name('eingangsrechnungen.index');
});

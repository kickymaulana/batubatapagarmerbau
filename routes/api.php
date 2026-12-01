<?php

use App\Http\Controllers\Api\WargaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/register', [WargaController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [WargaController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/layanan', [WargaController::class, 'layanan']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [WargaController::class, 'logout']);
        Route::get('/user', fn (Request $request) => $request->user());
        Route::get('/permohonan', [WargaController::class, 'permohonan']);
        Route::post('/permohonan', [WargaController::class, 'store']);
        Route::get('/permohonan/{permohonan}', [WargaController::class, 'show']);
        Route::get('/permohonan/{permohonan}/dokumen/{detail}', [WargaController::class, 'dokumen']);
        Route::get('/permohonan/{permohonan}/hasil', [WargaController::class, 'hasil']);
    });
});

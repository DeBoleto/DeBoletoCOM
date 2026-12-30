<?php

use App\Http\Controllers\Api\StageViewUploadController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Fotos de vista del escenario que sube el mapeador de deboletoadmin (firmadas, sin sesión).
Route::post('/mapa/vistas', StageViewUploadController::class)->name('api.map.views.store');

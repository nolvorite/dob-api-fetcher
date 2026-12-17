<?php

use App\Http\Controllers\Api\Ll97EntryController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/ll97-entries', [Ll97EntryController::class, 'index']);
Route::post('/ll97-entries/import', [Ll97EntryController::class, 'import']);
Route::put('/ll97-entries/{ll97Entry}/payment-object', [Ll97EntryController::class, 'savePaymentObject']);

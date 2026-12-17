<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\SampleController;
use App\Http\Controllers\ValidationController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/sample-results/{slug}', SampleController::class)->name('samples.show');

Route::post('/documents', [DocumentController::class, 'store'])
    ->middleware('throttle:uploads')
    ->name('documents.store');
Route::get('/documents/{id}', [DocumentController::class, 'show'])->name('documents.show');

Route::middleware('throttle:validate')->group(function (): void {
    Route::post('/validate', [ValidationController::class, 'validate'])->name('validate');
    Route::post('/export/csv', [ValidationController::class, 'csv'])->name('export.csv');
});

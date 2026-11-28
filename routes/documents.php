<?php

use App\Http\Controllers\DocumentController;
use App\Models\Document;
use Illuminate\Support\Facades\Route;

/*
| Documentações gerais (M1). {document} resolve só documentos gerais da empresa.
| Download autenticado, sempre attachment (D5), com throttle (D11).
*/

Route::middleware(['auth', 'company'])->prefix('documents')->name('documents.')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->can('viewAny', Document::class)->name('index');
    Route::get('/export', [DocumentController::class, 'export'])->can('export', Document::class)->middleware('throttle:10,1')->name('export');
    Route::get('/create', [DocumentController::class, 'create'])->can('create', Document::class)->name('create');
    Route::post('/', [DocumentController::class, 'store'])->can('create', Document::class)->name('store');
    Route::get('/{document}/edit', [DocumentController::class, 'edit'])->can('view', 'document')->name('edit');
    Route::get('/{document}/download', [DocumentController::class, 'download'])->can('download', 'document')->middleware('throttle:60,1')->name('download');
    Route::put('/{document}', [DocumentController::class, 'update'])->can('update', 'document')->name('update');
    Route::delete('/{document}', [DocumentController::class, 'destroy'])->can('delete', 'document')->name('destroy');
});

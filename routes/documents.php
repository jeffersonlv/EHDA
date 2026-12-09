<?php

use App\Http\Controllers\DocumentController;
use App\Models\Document;
use Illuminate\Support\Facades\Route;

/*
| Documentações gerais (M1). {document} resolve só documentos gerais da empresa.
| Download autenticado, sempre attachment (D5). Limites por usuário com contadores
| separados (D11, QA1-02, SEC1-02): exports, downloads e document-uploads.
*/

Route::middleware(['auth', 'company'])->prefix('documents')->name('documents.')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->can('viewAny', Document::class)->name('index');
    Route::get('/export', [DocumentController::class, 'export'])->can('export', Document::class)->middleware(['throttle:exports', 'plan.exports'])->name('export');
    Route::get('/create', [DocumentController::class, 'create'])->can('create', Document::class)->name('create');
    Route::post('/', [DocumentController::class, 'store'])->can('create', Document::class)->middleware('throttle:document-uploads')->name('store');
    Route::get('/{document}/edit', [DocumentController::class, 'edit'])->can('view', 'document')->name('edit');
    Route::get('/{document}/download', [DocumentController::class, 'download'])->can('download', 'document')->middleware('throttle:downloads')->name('download');
    Route::put('/{document}', [DocumentController::class, 'update'])->can('update', 'document')->middleware('throttle:document-uploads')->name('update');
    Route::delete('/{document}', [DocumentController::class, 'destroy'])->can('delete', 'document')->name('destroy');
    Route::post('/{document}/restore', [DocumentController::class, 'restore'])->withTrashed()->can('delete', 'document')->name('restore');
});

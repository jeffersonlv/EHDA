<?php

use App\Http\Controllers\QuoteAnswerController;
use App\Http\Controllers\QuoteComparisonController;
use App\Http\Controllers\QuoteController;
use App\Models\Quote;
use Illuminate\Support\Facades\Route;

/*
| Orçamentos (M3). {quote} por UUID com o escopo da empresa (outra empresa => 404). Produto,
| fornecedor, contato e item de edital chegam por UUID no corpo/consulta e são resolvidos no
| escopo. Não há rota aninhada; qualquer uma nova usa scopeBindings() + teste A x A' (SEC1-07).
| Limitadores nomeados do M1: exports, downloads e document-uploads (contadores separados).
*/

Route::middleware(['auth', 'company'])->prefix('quotes')->name('quotes.')->group(function () {
    Route::get('/', [QuoteController::class, 'index'])->can('viewAny', Quote::class)->name('index');
    Route::get('/export', [QuoteController::class, 'export'])->can('export', Quote::class)->middleware(['throttle:exports', 'plan.exports'])->name('export');
    Route::get('/compare', [QuoteComparisonController::class, 'index'])->can('viewAny', Quote::class)->name('compare');
    Route::get('/compare/export', [QuoteComparisonController::class, 'export'])->can('export', Quote::class)->middleware(['throttle:exports', 'plan.exports'])->name('compare.export');
    Route::get('/create', [QuoteController::class, 'create'])->can('create', Quote::class)->name('create');
    Route::post('/', [QuoteController::class, 'store'])->can('create', Quote::class)->name('store');
    Route::get('/{quote}', [QuoteAnswerController::class, 'show'])->can('view', 'quote')->name('show');
    Route::put('/{quote}/answer', [QuoteAnswerController::class, 'update'])->can('update', 'quote')->middleware('throttle:document-uploads')->name('answer');
    Route::get('/{quote}/attachment', [QuoteAnswerController::class, 'attachment'])->can('view', 'quote')->middleware('throttle:downloads')->name('attachment');
    Route::delete('/{quote}', [QuoteController::class, 'destroy'])->can('delete', 'quote')->name('destroy');
    Route::post('/{quote}/restore', [QuoteController::class, 'restore'])->withTrashed()->can('delete', 'quote')->name('restore');
});

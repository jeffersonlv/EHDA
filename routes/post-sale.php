<?php

use App\Http\Controllers\CommitmentNoteController;
use App\Http\Controllers\PostSaleController;
use App\Http\Controllers\TenderResultController;
use App\Models\CommitmentNote;
use Illuminate\Support\Facades\Route;

/*
| Resultado e pós-venda (M5a). {tender} por UUID com o escopo da empresa (outra empresa => 404).
| Todas as filhas dentro de scopeBindings() (SEC1-07): {commitmentNote} é do edital da URL; nota de outro
| edital da mesma empresa => 404 (teste A x A'). Compra, nota fiscal e exportação entram no M5b.
| /create vem antes de /{commitmentNote}.
*/

Route::middleware(['auth', 'company'])->prefix('tenders')->name('tenders.')->scopeBindings()->group(function () {
    Route::get('/{tender}/results', [TenderResultController::class, 'show'])->can('viewResult', 'tender')->name('results.show');
    Route::get('/{tender}/results/edit', [TenderResultController::class, 'edit'])->can('updateResult', 'tender')->name('results.edit');
    Route::put('/{tender}/results', [TenderResultController::class, 'update'])->can('updateResult', 'tender')->name('results.update');

    Route::get('/{tender}/post-sale', [PostSaleController::class, 'show'])->can('viewPostSale', 'tender')->name('post-sale.show');

    Route::get('/{tender}/commitment-notes/create', [CommitmentNoteController::class, 'create'])->can('viewPostSale', 'tender')->can('create', CommitmentNote::class)->name('commitment-notes.create');
    Route::post('/{tender}/commitment-notes', [CommitmentNoteController::class, 'store'])->can('viewPostSale', 'tender')->can('create', CommitmentNote::class)->name('commitment-notes.store');
    Route::get('/{tender}/commitment-notes/{commitmentNote}/edit', [CommitmentNoteController::class, 'edit'])->can('viewPostSale', 'tender')->can('update', 'commitmentNote')->name('commitment-notes.edit');
    Route::put('/{tender}/commitment-notes/{commitmentNote}', [CommitmentNoteController::class, 'update'])->can('viewPostSale', 'tender')->can('update', 'commitmentNote')->name('commitment-notes.update');
    Route::delete('/{tender}/commitment-notes/{commitmentNote}', [CommitmentNoteController::class, 'destroy'])->can('viewPostSale', 'tender')->can('delete', 'commitmentNote')->name('commitment-notes.destroy');
});

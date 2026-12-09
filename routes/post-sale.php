<?php

use App\Http\Controllers\CommitmentNoteController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PostSaleAttachmentController;
use App\Http\Controllers\PostSaleController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\TenderResultController;
use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Models\Purchase;
use Illuminate\Support\Facades\Route;

/*
| Resultado e pós-venda (M5a). {tender} por UUID com o escopo da empresa (outra empresa => 404).
| Todas as filhas dentro de scopeBindings() (SEC1-07): {commitmentNote} é do edital da URL; nota de outro
| edital da mesma empresa => 404 (teste A x A'). Compra (M5b) por item de empenho e nota fiscal (A03a) por empenho, ambas sem UUID próprio na URL; exportação CSV do edital (A03a).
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

    // M5b: compra por item de empenho. Exige "Margens" (PurchasePolicy); edit/update/destroy autorizam depois do 404.
    Route::get('/{tender}/commitment-note-items/{commitmentNoteItem}/purchase/create', [PurchaseController::class, 'create'])->can('viewPostSale', 'tender')->can('create', Purchase::class)->name('purchases.create');
    Route::post('/{tender}/commitment-note-items/{commitmentNoteItem}/purchase', [PurchaseController::class, 'store'])->can('viewPostSale', 'tender')->can('create', Purchase::class)->name('purchases.store');
    Route::get('/{tender}/commitment-note-items/{commitmentNoteItem}/purchase/edit', [PurchaseController::class, 'edit'])->can('viewPostSale', 'tender')->name('purchases.edit');
    Route::put('/{tender}/commitment-note-items/{commitmentNoteItem}/purchase', [PurchaseController::class, 'update'])->can('viewPostSale', 'tender')->name('purchases.update');
    Route::delete('/{tender}/commitment-note-items/{commitmentNoteItem}/purchase', [PurchaseController::class, 'destroy'])->can('viewPostSale', 'tender')->name('purchases.destroy');
    // A03a: nota fiscal do empenho (1:1). Registrar/editar/excluir exigem só a ação em pós-venda (InvoicePolicy); o tributo real exige "Margens" no request.
    Route::get('/{tender}/commitment-notes/{commitmentNote}/invoice/create', [InvoiceController::class, 'create'])->can('viewPostSale', 'tender')->can('create', Invoice::class)->name('invoices.create');
    Route::post('/{tender}/commitment-notes/{commitmentNote}/invoice', [InvoiceController::class, 'store'])->can('viewPostSale', 'tender')->can('create', Invoice::class)->name('invoices.store');
    Route::get('/{tender}/commitment-notes/{commitmentNote}/invoice/edit', [InvoiceController::class, 'edit'])->can('viewPostSale', 'tender')->name('invoices.edit');
    Route::put('/{tender}/commitment-notes/{commitmentNote}/invoice', [InvoiceController::class, 'update'])->can('viewPostSale', 'tender')->name('invoices.update');
    Route::delete('/{tender}/commitment-notes/{commitmentNote}/invoice', [InvoiceController::class, 'destroy'])->can('viewPostSale', 'tender')->name('invoices.destroy');

    // A03b: anexo único por registro (P13): PDF do empenho e PDF/XML da NF. O tipo vem do default "kind". Baixar = Ver em pós-venda; enviar/trocar/remover = Editar (policy do registro, no controller).
    foreach (['note' => 'commitment-notes/{commitmentNote}/attachment', 'invoice' => 'commitment-notes/{commitmentNote}/invoice/attachment'] as $kind => $uri) {
        $name = $kind === 'note' ? 'commitment-notes.attachment.' : 'invoices.attachment.';
        Route::get("/{tender}/{$uri}", [PostSaleAttachmentController::class, 'download'])->can('viewPostSale', 'tender')->middleware('throttle:downloads')->defaults('kind', $kind)->name($name.'download');
        Route::post("/{tender}/{$uri}", [PostSaleAttachmentController::class, 'store'])->can('viewPostSale', 'tender')->middleware('throttle:document-uploads')->defaults('kind', $kind)->name($name.'store');
        Route::delete("/{tender}/{$uri}", [PostSaleAttachmentController::class, 'destroy'])->can('viewPostSale', 'tender')->defaults('kind', $kind)->name($name.'destroy');
    }

    // A03a: exportação CSV do pós-venda do edital (uma linha por item de empenho; colunas financeiras só com Margens).
    Route::get('/{tender}/post-sale/export', [PostSaleController::class, 'export'])->can('viewPostSale', 'tender')->can('export', CommitmentNote::class)->middleware(['throttle:exports', 'plan.exports'])->name('post-sale.export');

    // M6a: recebimento da compra (Editar em pós-venda, sem "Margens"); a policy da compra decide depois do 404.
    Route::patch('/{tender}/purchases/{commitmentNoteItem}/received', [PurchaseController::class, 'received'])->can('viewPostSale', 'tender')->name('purchases.received');
    Route::delete('/{tender}/purchases/{commitmentNoteItem}/received', [PurchaseController::class, 'unreceived'])->can('viewPostSale', 'tender')->name('purchases.unreceived');
});

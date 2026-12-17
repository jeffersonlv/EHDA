<?php

use App\Http\Controllers\TenderCalendarController;
use App\Http\Controllers\TenderClarificationController;
use App\Http\Controllers\TenderController;
use App\Http\Controllers\TenderDocumentController;
use App\Models\Tender;
use Illuminate\Support\Facades\Route;

/*
| Editais (M2). {tender} por UUID com o escopo da empresa (outra empresa ⇒ 404).
| Filhas com scopeBindings(): {document} = específico DESTE edital; {generalDocument} = geral
| anexado a ele. Itens e esclarecimento são editados no formulário do edital (D4).
| Limitadores nomeados do M1 (QA1-02, SEC1-02): exports, downloads e document-uploads.
*/

Route::middleware(['auth', 'company'])->prefix('tenders')->name('tenders.')->group(function () {
    Route::get('/', [TenderController::class, 'index'])->can('viewAny', Tender::class)->name('index');
    Route::get('/export', [TenderController::class, 'export'])->can('export', Tender::class)->middleware(['throttle:exports', 'plan.exports'])->name('export');
    Route::get('/create', [TenderController::class, 'create'])->can('create', Tender::class)->name('create');
    Route::post('/', [TenderController::class, 'store'])->can('create', Tender::class)->name('store');
    Route::get('/{tender}', [TenderController::class, 'show'])->can('view', 'tender')->name('show');
    Route::get('/{tender}/calendar.ics', [TenderCalendarController::class, 'ics'])->can('view', 'tender')->name('calendar');
    Route::get('/{tender}/edit', [TenderController::class, 'edit'])->can('update', 'tender')->name('edit');
    Route::put('/{tender}', [TenderController::class, 'update'])->can('update', 'tender')->name('update');
    Route::delete('/{tender}', [TenderController::class, 'destroy'])->can('delete', 'tender')->name('destroy');

    Route::get('/{tender}/clarifications', TenderClarificationController::class)->can('view', 'tender')->name('clarifications');

    Route::scopeBindings()->group(function () {
        Route::get('/{tender}/documents', [TenderDocumentController::class, 'index'])->can('view', 'tender')->name('documents.index');
        Route::post('/{tender}/documents', [TenderDocumentController::class, 'store'])->can('update', 'tender')->middleware('throttle:document-uploads')->name('documents.store');
        Route::post('/{tender}/documents/attach', [TenderDocumentController::class, 'attach'])->can('update', 'tender')->name('documents.attach');
        Route::delete('/{tender}/general-documents/{generalDocument}', [TenderDocumentController::class, 'detach'])->can('update', 'tender')->name('documents.detach');
        Route::delete('/{tender}/documents/{document}', [TenderDocumentController::class, 'destroy'])->can('update', 'tender')->name('documents.destroy');
        Route::get('/{tender}/documents/{document}/download', [TenderDocumentController::class, 'download'])->can('view', 'tender')->middleware('throttle:downloads')->name('documents.download');
    });
});

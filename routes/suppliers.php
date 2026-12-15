<?php

use App\Http\Controllers\SupplierCatalogController;
use App\Http\Controllers\SupplierController;
use App\Models\Supplier;
use Illuminate\Support\Facades\Route;

/*
| Fornecedores + contatos (M1). Contatos são editados no formulário do fornecedor (D1).
*/

Route::middleware(['auth', 'company'])->prefix('suppliers')->name('suppliers.')->group(function () {
    Route::get('/', [SupplierController::class, 'index'])->can('viewAny', Supplier::class)->name('index');
    Route::get('/export', [SupplierController::class, 'export'])->can('export', Supplier::class)->middleware(['throttle:exports', 'plan.exports'])->name('export');
    Route::get('/create', [SupplierController::class, 'create'])->can('create', Supplier::class)->name('create');
    Route::post('/', [SupplierController::class, 'store'])->can('create', Supplier::class)->name('store');
    Route::get('/{supplier}', [SupplierController::class, 'show'])->can('view', 'supplier')->name('show');
    Route::put('/{supplier}', [SupplierController::class, 'update'])->can('update', 'supplier')->name('update');
    Route::delete('/{supplier}', [SupplierController::class, 'destroy'])->can('delete', 'supplier')->name('destroy');
    Route::post('/{supplier}/catalog', [SupplierCatalogController::class, 'store'])->can('update', 'supplier')->middleware('throttle:document-uploads')->name('catalog.store');
    Route::get('/{supplier}/catalog/{item}/download', [SupplierCatalogController::class, 'download'])->can('view', 'supplier')->middleware('throttle:downloads')->name('catalog.download');
    Route::get('/{supplier}/catalog/{item}/view', [SupplierCatalogController::class, 'view'])->can('view', 'supplier')->middleware('throttle:downloads')->name('catalog.view');
    Route::delete('/{supplier}/catalog/{item}', [SupplierCatalogController::class, 'destroy'])->can('update', 'supplier')->name('catalog.destroy');
    Route::post('/{supplier}/restore', [SupplierController::class, 'restore'])->withTrashed()->can('delete', 'supplier')->name('restore');
});

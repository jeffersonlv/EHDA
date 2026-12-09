<?php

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
    Route::post('/{supplier}/restore', [SupplierController::class, 'restore'])->withTrashed()->can('delete', 'supplier')->name('restore');
});

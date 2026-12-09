<?php

use App\Http\Controllers\PublicBodyController;
use App\Models\PublicBody;
use Illuminate\Support\Facades\Route;

/*
| Órgãos públicos (M1). auth + company; {publicBody} por UUID com o escopo da empresa
| (outra empresa → 404) + can: na rota + authorize() no controller (sem permissão → 403).
| /export e /create antes das rotas com parâmetro.
*/

Route::middleware(['auth', 'company'])->prefix('public-bodies')->name('public-bodies.')->group(function () {
    Route::get('/', [PublicBodyController::class, 'index'])->can('viewAny', PublicBody::class)->name('index');
    Route::get('/export', [PublicBodyController::class, 'export'])->can('export', PublicBody::class)->middleware(['throttle:exports', 'plan.exports'])->name('export');
    Route::get('/create', [PublicBodyController::class, 'create'])->can('create', PublicBody::class)->name('create');
    Route::post('/', [PublicBodyController::class, 'store'])->can('create', PublicBody::class)->middleware('throttle:60,1')->name('store');
    Route::get('/{publicBody}/edit', [PublicBodyController::class, 'edit'])->can('view', 'publicBody')->name('edit');
    Route::put('/{publicBody}', [PublicBodyController::class, 'update'])->can('update', 'publicBody')->name('update');
    Route::delete('/{publicBody}', [PublicBodyController::class, 'destroy'])->can('delete', 'publicBody')->name('destroy');
    Route::post('/{publicBody}/restore', [PublicBodyController::class, 'restore'])->withTrashed()->can('delete', 'publicBody')->name('restore');
});

<?php

use App\Http\Controllers\PublicNoticeController;
use Illuminate\Support\Facades\Route;

/*
| Licitações abertas do PNCP (ADR-0023, fase 1). Lê só o banco local; nunca chama a API durante a requisição (D10).
| Módulo desativado => 404; ativo sem "Ver" => 403 (checado no controller).
*/
Route::middleware(['auth', 'company', 'throttle:public-notices'])->prefix('licitacoes-abertas')->name('public-notices.')->group(function () {
    Route::get('/', [PublicNoticeController::class, 'index'])->name('index');
    Route::get('/{notice}', [PublicNoticeController::class, 'show'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('show');
});

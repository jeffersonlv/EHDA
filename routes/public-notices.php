<?php

use App\Http\Controllers\PublicNoticeController;
use Illuminate\Support\Facades\Route;

/*
| Licitações abertas do PNCP (ADR-0023, fase 1). Lê só o banco local; nunca chama a API durante a requisição (D10).
| Módulo desativado => 404; ativo sem "Ver" => 403 (checado no controller).
| Buscar itens só põe a licitação na fila do coletor (ehda:pncp-items); a API é chamada pelo cron, não pela tela.
*/
Route::middleware(['auth', 'company', 'throttle:public-notices'])->prefix('licitacoes-abertas')->name('public-notices.')->group(function () {
    Route::get('/', [PublicNoticeController::class, 'index'])->name('index');
    Route::get('/favoritos', [PublicNoticeController::class, 'favorites'])->name('favorites');
    Route::post('/{notice}/favorito', [PublicNoticeController::class, 'favorite'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('favorite');
    Route::delete('/{notice}/favorito', [PublicNoticeController::class, 'unfavorite'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('unfavorite');
    Route::get('/{notice}', [PublicNoticeController::class, 'show'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('show');
    Route::get('/{notice}/itens', [PublicNoticeController::class, 'items'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('items');
    Route::post('/{notice}/itens', [PublicNoticeController::class, 'requestItems'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('items.request');
    Route::get('/{notice}/itens/comparar', [PublicNoticeController::class, 'compare'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('items.compare');
    Route::post('/{notice}/itens/comparar', [PublicNoticeController::class, 'updateItems'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('items.update');
    Route::post('/{notice}/itens/demora', [PublicNoticeController::class, 'reportItemsDelay'])
        ->where('notice', '[0-9a-fA-F-]{36}')
        ->name('items.delay');
});

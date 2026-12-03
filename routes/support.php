<?php

use App\Http\Controllers\Support\ImpersonationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Acesso de suporte (ADR-0016): "Acessar como"
|--------------------------------------------------------------------------
|
| Início: só o admin da plataforma (senão 404), pela empresa e usuário da URL. Fim: só quem está em
| acesso de suporte (senão 404). Só POST (CSRF). O middleware EnforceImpersonation (grupo web) aplica
| validade de 60 minutos e os bloqueios.
*/

Route::middleware('auth')->prefix('support/impersonation')->name('support.impersonation.')->group(function () {
    Route::post('/end', [ImpersonationController::class, 'end'])->name('end');

    Route::post('/{company}/{user}', [ImpersonationController::class, 'start'])
        ->middleware(['platform-admin', 'acting-company', 'can:update,company', 'throttle:30,1'])
        ->scopeBindings()
        ->name('start');
});

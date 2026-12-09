<?php

use App\Http\Controllers\PriceSimulationController;
use App\Models\PriceSimulation;
use Illuminate\Support\Facades\Route;

/*
| Calculadora de precificação (M4). {simulation} por UUID com o escopo da empresa (outra empresa => 404).
| Orçamento e item de edital chegam por UUID na consulta/corpo e são resolvidos no escopo, com o "Ver"
| do módulo de origem. Não há rota aninhada; qualquer uma nova usa scopeBindings() + teste A x A' (SEC1-07).
| /export vem antes de /{simulation}.
*/

Route::middleware(['auth', 'company'])->prefix('calculator')->name('price-simulations.')->group(function () {
    Route::get('/', [PriceSimulationController::class, 'index'])->can('viewAny', PriceSimulation::class)->name('index');
    Route::post('/preview', [PriceSimulationController::class, 'preview'])->can('viewAny', PriceSimulation::class)->name('preview');
    Route::get('/simulations', [PriceSimulationController::class, 'saved'])->can('viewAny', PriceSimulation::class)->name('saved');
    Route::get('/simulations/export', [PriceSimulationController::class, 'export'])->can('export', PriceSimulation::class)->middleware(['throttle:exports', 'plan.exports'])->name('export');
    Route::post('/simulations', [PriceSimulationController::class, 'store'])->can('create', PriceSimulation::class)->name('store');
    Route::get('/simulations/{simulation}', [PriceSimulationController::class, 'show'])->can('view', 'simulation')->name('show');
    Route::put('/simulations/{simulation}', [PriceSimulationController::class, 'update'])->can('update', 'simulation')->name('update');
    Route::delete('/simulations/{simulation}', [PriceSimulationController::class, 'destroy'])->can('delete', 'simulation')->name('destroy');
});

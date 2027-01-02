<?php

use App\Http\Controllers\Kanban\ActivityController;
use App\Http\Controllers\Kanban\BoardController;
use App\Http\Controllers\Kanban\CardController;
use App\Http\Controllers\Kanban\ColumnController;
use App\Http\Controllers\Kanban\SubtaskController;
use App\Models\KanbanBoard;
use Illuminate\Support\Facades\Route;

/*
| Kanban da empresa (ADR-0030), módulo adicional. Desativado, de outra empresa ou privado => 404; sem a permissão => 403.
| Coluna, cartão e subtarefa são autorizados pelo quadro e resolvidos dentro dele (scopeBindings).
*/

Route::middleware(['auth', 'company', 'addon:kanban'])->prefix('kanban')->name('kanban.')->scopeBindings()->group(function () {
    Route::get('/', [BoardController::class, 'index'])->can('viewAny', KanbanBoard::class)->name('index');
    Route::get('/create', [BoardController::class, 'create'])->can('create', KanbanBoard::class)->name('create');
    Route::post('/', [BoardController::class, 'store'])->can('create', KanbanBoard::class)->name('store');

    Route::prefix('{board}')->group(function () {
        Route::get('/', [BoardController::class, 'show'])->can('view', 'board')->name('show');
        Route::get('/edit', [BoardController::class, 'edit'])->can('update', 'board')->name('edit');
        Route::put('/', [BoardController::class, 'update'])->can('update', 'board')->name('update');
        Route::delete('/', [BoardController::class, 'destroy'])->can('delete', 'board')->name('destroy');
        Route::get('/activity', ActivityController::class)->can('view', 'board')->name('activity');

        Route::middleware('can:updateContent,board')->prefix('columns')->name('columns.')->group(function () {
            Route::get('/', [ColumnController::class, 'index'])->name('index');
            Route::get('/create', [ColumnController::class, 'create'])->name('create');
            Route::post('/', [ColumnController::class, 'store'])->name('store');
            Route::get('/{column}/edit', [ColumnController::class, 'edit'])->name('edit');
            Route::put('/{column}', [ColumnController::class, 'update'])->name('update');
            Route::post('/{column}/shift', [ColumnController::class, 'shift'])->name('shift');
            Route::delete('/{column}', [ColumnController::class, 'destroy'])->can('delete', 'board')->name('destroy');
        });

        Route::prefix('cards')->name('cards.')->group(function () {
            Route::post('/', [CardController::class, 'store'])->can('addCards', 'board')->name('store');
            Route::get('/{card}', [CardController::class, 'show'])->can('view', 'board')->name('show');
            Route::put('/{card}', [CardController::class, 'update'])->can('updateContent', 'board')->name('update');
            Route::post('/{card}/move', [CardController::class, 'move'])->can('updateContent', 'board')->name('move');
            Route::delete('/{card}', [CardController::class, 'destroy'])->can('delete', 'board')->name('destroy');
            Route::post('/{card}/duplicate', [CardController::class, 'duplicate'])->can('addCards', 'board')->name('duplicate');
            Route::post('/{card}/archive', [CardController::class, 'archive'])->can('updateContent', 'board')->name('archive');
            Route::post('/{card}/restore', [CardController::class, 'restore'])->can('updateContent', 'board')->name('restore');
        });

        Route::middleware('can:updateContent,board')->prefix('cards/{card}/subtasks')->name('subtasks.')->group(function () {
            Route::post('/', [SubtaskController::class, 'store'])->name('store');
            Route::post('/{subtask}/toggle', [SubtaskController::class, 'toggle'])->name('toggle');
            Route::delete('/{subtask}', [SubtaskController::class, 'destroy'])->name('destroy');
        });
    });
});

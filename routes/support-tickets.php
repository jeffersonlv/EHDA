<?php

use App\Http\Controllers\Admin\SupportTicketController;
use App\Http\Controllers\Support\TicketController;
use App\Models\Company;
use App\Models\SupportTicket;
use Illuminate\Support\Facades\Route;

/*
| Chamados de suporte (ADR-0028): o cliente abre e acompanha; o admin da plataforma responde.
*/

Route::middleware(['auth', 'company'])->prefix('chamados')->name('support-tickets.')->group(function () {
    Route::get('/', [TicketController::class, 'index'])->can('viewAny', SupportTicket::class)->name('index');
    Route::get('/novo', [TicketController::class, 'create'])->can('create', SupportTicket::class)->name('create');
    Route::post('/', [TicketController::class, 'store'])->can('create', SupportTicket::class)->middleware('throttle:10,1')->name('store');
    Route::get('/{ticket}', [TicketController::class, 'show'])->can('view', 'ticket')->name('show');
    Route::post('/{ticket}/mensagens', [TicketController::class, 'reply'])->can('update', 'ticket')->middleware('throttle:10,1')->name('reply');
    Route::patch('/{ticket}/encerrar', [TicketController::class, 'close'])->can('update', 'ticket')->name('close');
});

Route::middleware(['auth', 'platform-admin'])->prefix('admin/chamados')->name('admin.support-tickets.')->can('viewAny', Company::class)->group(function () {
    Route::get('/', [SupportTicketController::class, 'index'])->name('index');
    Route::get('/{ticket}', [SupportTicketController::class, 'show'])->whereUuid('ticket')->name('show');
    Route::post('/{ticket}/mensagens', [SupportTicketController::class, 'reply'])->whereUuid('ticket')->name('reply');
    Route::patch('/{ticket}/encerrar', [SupportTicketController::class, 'close'])->whereUuid('ticket')->name('close');
});

<?php

use App\Http\Controllers\Admin\DashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Área do administrador da plataforma (/admin)
|--------------------------------------------------------------------------
|
| Qualquer outro usuário recebe 404 (não revela a área). No M0: lista somente
| leitura das empresas; CRUD web de empresas no M6 (P1).
|
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'platform-admin'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
});

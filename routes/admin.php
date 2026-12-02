<?php

use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\DashboardController;
use App\Models\Company;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Área do administrador da plataforma (/admin)
|--------------------------------------------------------------------------
|
| Qualquer outro usuário recebe 404 (não revela a área). No M0: lista somente
| leitura das empresas; M6b: criar (com o primeiro Admin), editar, suspender e reativar. Sem excluir.
|
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'platform-admin'])->group(function () {
    Route::get('/', DashboardController::class)->can('viewAny', Company::class)->name('dashboard');

    Route::get('/companies/create', [CompanyController::class, 'create'])->can('create', Company::class)->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->can('create', Company::class)->name('companies.store');
    Route::get('/companies/credentials', [CompanyController::class, 'credentials'])->can('viewAny', Company::class)->name('companies.credentials');
    Route::get('/companies/{company}', [CompanyController::class, 'edit'])->can('update', 'company')->name('companies.edit');
    Route::put('/companies/{company}', [CompanyController::class, 'update'])->can('update', 'company')->name('companies.update');
    Route::post('/companies/{company}/admins/{admin}/password', [CompanyController::class, 'reissueAdminPassword'])->can('update', 'company')->middleware('throttle:password-reset-admin')->name('companies.admin-password');
    Route::patch('/companies/{company}/status', [CompanyController::class, 'status'])->can('suspend', 'company')->name('companies.status');
});

<?php

use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\CompanyModuleController;
use App\Http\Controllers\Admin\CompanyRoleController;
use App\Http\Controllers\Admin\CompanyUserController;
use App\Http\Controllers\Admin\CompanyUserPermissionController;
use App\Http\Controllers\Admin\CompanyUserTwoFactorController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\PlanLimitController;
use App\Http\Controllers\Admin\PncpStatusController;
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

    // Financeiro da plataforma (A06): só o admin da plataforma; outros recebem 404 pelo middleware.
    Route::prefix('financeiro')->name('finance.')->can('viewAny', Company::class)->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('/saidas', [FinanceController::class, 'expenses'])->name('expenses');
        Route::post('/saidas', [FinanceController::class, 'storeExpense'])->name('expenses.store');
        Route::post('/saidas/{expense}/estorno', [FinanceController::class, 'reverseExpense'])->name('expenses.reverse');
        Route::post('/pagamentos', [FinanceController::class, 'storePayment'])->name('payments.store');
        Route::post('/impostos', [FinanceController::class, 'storeTaxRule'])->name('tax.store');
        Route::put('/alertas', [FinanceController::class, 'alertPreference'])->name('alerts.update');
        Route::put('/precos', [FinanceController::class, 'updatePrices'])->name('prices.update');
    });

    // Status da coleta do PNCP (ADR-0023): só o admin da plataforma, somente leitura.
    Route::get('/pncp', [PncpStatusController::class, 'index'])->can('viewAny', Company::class)->name('pncp.index');

    // Cota de armazenamento por plano (sobrepõe config/plans.php): só o admin da plataforma.
    Route::prefix('planos')->name('plans.')->can('viewAny', Company::class)->group(function () {
        Route::get('/', [PlanLimitController::class, 'index'])->name('index');
        Route::put('/{plan}', [PlanLimitController::class, 'update'])->where('plan', 'silver|gold|diamond|ia')->name('update');
    });

    Route::get('/companies/create', [CompanyController::class, 'create'])->can('create', Company::class)->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->can('create', Company::class)->name('companies.store');
    Route::get('/companies/credentials', [CompanyController::class, 'credentials'])->can('viewAny', Company::class)->name('companies.credentials');
    Route::get('/companies/{company}', [CompanyController::class, 'edit'])->can('update', 'company')->name('companies.edit');
    Route::put('/companies/{company}', [CompanyController::class, 'update'])->can('update', 'company')->name('companies.update');
    Route::post('/companies/{company}/admins/{admin}/password', [CompanyController::class, 'reissueAdminPassword'])->can('update', 'company')->middleware('throttle:password-reset-admin')->name('companies.admin-password');
    Route::patch('/companies/{company}/status', [CompanyController::class, 'status'])->can('suspend', 'company')->name('companies.status');
    Route::get('/companies/{company}/plan', [CompanyController::class, 'planPage'])->can('update', 'company')->name('companies.plan.edit');
    Route::post('/companies/{company}/plan', [CompanyController::class, 'plan'])->can('update', 'company')->name('companies.plan');
    Route::post('/companies/{company}/plan/cancel', [CompanyController::class, 'cancelPlan'])->can('update', 'company')->name('companies.plan.cancel');
    Route::post('/companies/{company}/plan/modules/{module}', [CompanyModuleController::class, 'update'])->can('update', 'company')->name('companies.plan.modules');

    /*
    | Manutenção da empresa pela plataforma (ADR-0016): mesmas ações do Admin da empresa (M6b), sempre na
    | empresa da URL ("acting-company" define o contexto antes dos bindings; scopeBindings() resolve
    | {user}/{role} dentro dela, outra empresa => 404). Auditoria com meta.via = "platform".
    */
    Route::prefix('companies/{company}')->name('companies.')->middleware(['acting-company', 'can:update,company'])->scopeBindings()->group(function () {
        Route::get('/roles', [CompanyRoleController::class, 'index'])->name('roles.index');
        Route::get('/roles/create', [CompanyRoleController::class, 'create'])->name('roles.create');
        Route::post('/roles', [CompanyRoleController::class, 'store'])->name('roles.store');
        Route::get('/roles/{role}', [CompanyRoleController::class, 'edit'])->name('roles.edit');
        Route::put('/roles/{role}', [CompanyRoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [CompanyRoleController::class, 'destroy'])->name('roles.destroy');

        Route::get('/users', [CompanyUserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [CompanyUserController::class, 'create'])->name('users.create');
        Route::post('/users', [CompanyUserController::class, 'store'])->name('users.store');
        Route::get('/users/credentials', [CompanyUserController::class, 'credentials'])->name('users.credentials');
        Route::get('/users/{user}', [CompanyUserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [CompanyUserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/active', [CompanyUserController::class, 'active'])->name('users.active');
        Route::post('/users/{user}/reset-password', [CompanyUserController::class, 'resetPassword'])->middleware('throttle:password-reset-admin')->name('users.reset-password');
        Route::delete('/users/{user}/two-factor', [CompanyUserTwoFactorController::class, 'destroy'])->middleware('throttle:password-reset-admin')->name('users.two-factor.reset');
        Route::get('/users/{user}/permissions', [CompanyUserPermissionController::class, 'edit'])->name('users.permissions.edit');
        Route::put('/users/{user}/permissions', [CompanyUserPermissionController::class, 'update'])->name('users.permissions.update');
    });
});

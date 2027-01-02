<?php

use App\Http\Controllers\Settings\AuditLogController;
use App\Http\Controllers\Settings\CompanySettingsController;
use App\Http\Controllers\Settings\McpTokenController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\StorageController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\UserPermissionController;
use App\Http\Controllers\Settings\UserTwoFactorController;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Configurações da empresa (M6b): perfis, usuários, ajustes individuais e dados da empresa
|--------------------------------------------------------------------------
|
| Só o perfil Admin do sistema (ADR-0012: policies + Gate "manage-company"). {role} e {user}
| por UUID, resolvidos na empresa de quem age (outra empresa => 404). /create e /credentials
| antes dos parâmetros. Admin da plataforma => 404 (middleware "company").
*/

Route::middleware(['auth', 'company'])->prefix('settings')->name('settings.')->scopeBindings()->group(function () {
    Route::redirect('/', '/settings/users')->middleware('can:manage-company')->name('index');

    Route::get('/roles', [RoleController::class, 'index'])->can('viewAny', Role::class)->name('roles.index');
    Route::get('/roles/create', [RoleController::class, 'create'])->can('create', Role::class)->name('roles.create');
    Route::post('/roles', [RoleController::class, 'store'])->can('create', Role::class)->name('roles.store');
    Route::get('/roles/{role}', [RoleController::class, 'edit'])->can('view', 'role')->name('roles.edit');
    Route::put('/roles/{role}', [RoleController::class, 'update'])->can('update', 'role')->name('roles.update');
    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->can('delete', 'role')->name('roles.destroy');

    Route::get('/users', [UserController::class, 'index'])->can('viewAny', User::class)->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->can('create', User::class)->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->can('create', User::class)->name('users.store');
    Route::get('/users/credentials', [UserController::class, 'credentials'])->can('viewAny', User::class)->name('users.credentials');
    Route::get('/users/{user}', [UserController::class, 'edit'])->can('view', 'user')->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->can('update', 'user')->name('users.update');
    Route::patch('/users/{user}/active', [UserController::class, 'active'])->can('update', 'user')->name('users.active');
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->can('update', 'user')->middleware('throttle:password-reset-admin')->name('users.reset-password');
    Route::delete('/users/{user}/two-factor', [UserTwoFactorController::class, 'destroy'])->can('update', 'user')->middleware('throttle:password-reset-admin')->name('users.two-factor.reset');
    Route::get('/users/{user}/permissions', [UserPermissionController::class, 'edit'])->can('view', 'user')->name('users.permissions.edit');
    Route::put('/users/{user}/permissions', [UserPermissionController::class, 'update'])->can('update', 'user')->name('users.permissions.update');

    Route::get('/company', [CompanySettingsController::class, 'edit'])->middleware('can:manage-company')->name('company.edit');
    Route::put('/company', [CompanySettingsController::class, 'update'])->middleware('can:manage-company')->name('company.update');
    Route::post('/company/plan/cancel', [CompanySettingsController::class, 'cancelPlan'])->middleware('can:manage-company')->name('company.plan.cancel');
    Route::post('/company/plan/cancel/undo', [CompanySettingsController::class, 'undoPlanCancel'])->middleware('can:manage-company')->name('company.plan.cancel.undo');

    // Armazenamento da empresa (cota do plano): aba em Configurações, só o Admin da empresa.
    Route::get('/storage', [StorageController::class, 'show'])->middleware('can:manage-company')->name('storage.edit');
    Route::post('/storage/quota-request', [StorageController::class, 'requestQuota'])
        ->middleware(['can:manage-company', 'throttle:storage-quota'])
        ->name('storage.quota_request');

    // A04c: "Conectar minha IA" (tokens do MCP), só para o Admin da empresa.
    Route::get('/mcp', [McpTokenController::class, 'index'])->middleware('can:manage-company')->name('mcp.index');
    Route::post('/mcp', [McpTokenController::class, 'store'])->middleware('can:manage-company')->name('mcp.store');
    Route::post('/mcp/test', [McpTokenController::class, 'test'])->middleware('can:manage-company')->name('mcp.test');
    Route::delete('/mcp/{token}', [McpTokenController::class, 'revoke'])->middleware('can:manage-company')->name('mcp.revoke');

    // Logs da empresa (OWASP A09): trilha de auditoria filtrável, só o Admin da empresa.
    Route::get('/logs', [AuditLogController::class, 'index'])->middleware('can:manage-company')->name('logs.index');
});

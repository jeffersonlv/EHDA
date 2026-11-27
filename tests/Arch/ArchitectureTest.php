<?php

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Policies\CompanyScopedPolicy;

arch('models outside the allowlist use BelongsToCompany and HasPublicUuid')
    ->expect('App\Models')
    ->classes()
    ->toUseTraits([BelongsToCompany::class, HasPublicUuid::class])
    ->ignoring([
        // Tenant, usuário (carregado antes do escopo) e trilha de auditoria escrita pelo sistema.
        'App\Models\Company',
        'App\Models\User',
        'App\Models\AuditLog',
        // Filhas de Role/User sem URL; só lidas pelo pai já isolado (ADR-0012).
        'App\Models\RolePermission',
        'App\Models\UserPermissionOverride',
        'App\Models\Concerns',
    ]);

arch('controllers do not use the DB facade')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('no debugging functions are left')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('policies of company resources extend CompanyScopedPolicy')
    ->expect('App\Policies')
    ->classes()
    ->toExtend(CompanyScopedPolicy::class)
    ->ignoring(['App\Policies\CompanyPolicy', 'App\Policies\CompanyScopedPolicy']);

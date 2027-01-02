<?php

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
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
        // OAuth do MCP (A07): clientes são da plataforma e o código é lido no endpoint de token, sem usuário
        // logado (o escopo global não se aplica). A empresa vem do código, validado por hash e PKCE.
        'App\Models\OauthClient',
        'App\Models\OauthAuthCode',
        // Financeiro da plataforma (A06): tabelas da plataforma, lidas só pelo admin da plataforma (RF8).
        'App\Models\SubscriptionEvent',
        'App\Models\PlatformExpense',
        'App\Models\PlatformPayment',
        'App\Models\PlatformTaxRule',
        'App\Models\FinanceSnapshot',
        'App\Models\PlanPrice',
        // Cota de armazenamento por plano (sobrepõe config/plans.php): é da plataforma, não de empresa; só o admin da plataforma escreve.
        'App\Models\PlanStorageLimit',
        // Filhas de Role/User sem URL; só lidas pelo pai já isolado (ADR-0012).
        'App\Models\RolePermission',
        'App\Models\UserPermissionOverride',
        // Segredo do login em duas etapas (ADR-0029): filha de User sem URL.
        'App\Models\TwoFactorCredential',
        // Base do PNCP (ADR-0023, ADR-0003): dados públicos e globais, sem company_id; ficam no banco "pncp".
        'App\Models\Pncp',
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
    // SupportTicketPolicy (ADR-0028) não tem módulo de permissão: pedir ajuda não depende do perfil. Isolamento em SupportTicketsTest.
    ->ignoring(['App\Policies\CompanyPolicy', 'App\Policies\CompanyScopedPolicy', 'App\Policies\SupportTicketPolicy']);

arch('controllers do not touch files directly (only DocumentStorage)')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\Storage');

arch('M1 registration models are audited and isolated')
    ->expect(['App\Models\PublicBody', 'App\Models\Segment', 'App\Models\Product', 'App\Models\Supplier', 'App\Models\SupplierContact', 'App\Models\Document'])
    ->toUseTraits([BelongsToCompany::class, HasPublicUuid::class, Auditable::class]);

arch('M2 tender models are audited and isolated')
    ->expect(['App\Models\Tender', 'App\Models\TenderItem'])
    ->toUseTraits([BelongsToCompany::class, HasPublicUuid::class, Auditable::class]);

arch('Tender guards its deletion')
    ->expect('App\Models\Tender')
    ->toImplement(GuardsDeletion::class);

arch('M4 price simulations are audited, isolated and guard their deletion')
    ->expect('App\Models\PriceSimulation')
    ->toUseTraits([BelongsToCompany::class, HasPublicUuid::class, Auditable::class])
    ->toImplement(GuardsDeletion::class);

arch('the price calculator is a pure function: no database, auth or facades')
    ->expect('App\Support\Pricing\PriceCalculator')
    ->not->toUse(['Illuminate\Support\Facades\DB', 'Illuminate\Support\Facades\Auth', 'Illuminate\Database\Eloquent\Model']);

arch('M5a commitment notes are audited, isolated and guard their deletion')
    ->expect('App\Models\CommitmentNote')
    ->toUseTraits([BelongsToCompany::class, HasPublicUuid::class, Auditable::class])
    ->toImplement(GuardsDeletion::class);

arch('M5a commitment note items are isolated')
    ->expect('App\Models\CommitmentNoteItem')
    ->toUseTraits([BelongsToCompany::class, HasPublicUuid::class]);

arch('the post-sale calculations are pure functions: no database, auth or facades')
    ->expect(['App\Support\PostSale\AwardedTotal', 'App\Support\PostSale\CommitmentArithmetic'])
    ->not->toUse(['Illuminate\Support\Facades', 'Illuminate\Database', 'App\Models']);

// Risco R1 (M6, 3.2): a heurística pt-BR ("1.500" = mil e quinhentos) só existe na borda; serviços e classes puras recebem decimal canônico.
arch('BrazilianNumber is used only at the edge, never in services or pure classes')
    ->expect('App\Support\BrazilianNumber')
    ->not->toBeUsedIn([
        'App\Services',
        'App\Support\Pricing',
        'App\Support\PostSale',
        'App\Models',
    ]);

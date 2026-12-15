<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\PlanStorageLimit;
use App\Services\Documents\DocumentStorage;
use App\Services\Plans\PlanCatalog;
use App\Services\Plans\PlanManager;
use Illuminate\Validation\ValidationException;

/*
| Cota de armazenamento por plano definida pelo admin da plataforma (sobrepõe config/plans.php).
| Só o admin da plataforma altera; empresas recebem 404 em /admin. Vale para todas as empresas do plano.
*/

const MB_LIMIT = 1048576;

it('lets the platform admin set the storage of a paid plan, used by every company of that plan', function () {
    $companyA = Company::factory()->create();
    app(PlanManager::class)->createManual($companyA, 'gold');

    $this->actingAs(platformAdmin())
        ->put(route('admin.plans.update', 'gold'), ['storage_mb' => 1024])
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    expect(PlanStorageLimit::query()->where('plan', 'gold')->value('storage_mb'))->toBe(1024);
    expect(app(PlanCatalog::class)->storageMb('gold'))->toBe(1024);
    expect(app(DocumentStorage::class)->quotaBytes($companyA))->toBe(1024 * MB_LIMIT);

    $log = AuditLog::query()->where('action', 'plans.storage_limit_updated')->sole();
    expect($log->meta)->toMatchArray(['plan' => 'gold', 'before_mb' => 500, 'after_mb' => 1024]);
});

it('enforces the custom quota on uploads', function () {
    $company = Company::factory()->create();
    app(PlanManager::class)->createManual($company, 'gold');
    PlanStorageLimit::query()->create(['plan' => 'gold', 'storage_mb' => 1]);

    expect(fn () => app(DocumentStorage::class)->ensureQuota($company, 2 * MB_LIMIT))
        ->toThrow(ValidationException::class);
});

it('keeps the plan without uploads at 0 MB', function () {
    $this->actingAs(platformAdmin())
        ->put(route('admin.plans.update', 'silver'), ['storage_mb' => 5])
        ->assertSessionHasErrors('storage_mb', errorBag: 'plan_silver');

    expect(PlanStorageLimit::query()->where('plan', 'silver')->exists())->toBeFalse();
    expect(app(PlanCatalog::class)->storageMb('silver'))->toBe(0);
});

it('rejects negative, fractional and oversized values', function (mixed $value) {
    $this->actingAs(platformAdmin())
        ->put(route('admin.plans.update', 'diamond'), ['storage_mb' => $value])
        ->assertSessionHasErrors('storage_mb', errorBag: 'plan_diamond');

    expect(PlanStorageLimit::query()->where('plan', 'diamond')->exists())->toBeFalse();
})->with([
    'negativo' => [-1],
    'fracionado' => ['1.5'],
    'acima do máximo' => [PlanCatalog::MAX_STORAGE_MB + 1],
    'vazio' => [''],
]);

it('hides the plan limits from company admins and members, with 404', function () {
    $company = Company::factory()->create();
    $this->actingAs(companyAdminFor($company))->get(route('admin.plans.index'))->assertNotFound();
    $this->actingAs(companyAdminFor($company))->put(route('admin.plans.update', 'gold'), ['storage_mb' => 1])->assertNotFound();
    expect(PlanStorageLimit::query()->count())->toBe(0);
});

it('does not accept an unknown plan key', function () {
    $this->actingAs(platformAdmin())
        ->put('/admin/planos/platinum', ['storage_mb' => 10])
        ->assertNotFound();
});

it('shows the current quota of each plan to the platform admin', function () {
    PlanStorageLimit::query()->create(['plan' => 'diamond', 'storage_mb' => 4096]);

    $this->actingAs(platformAdmin())
        ->get(route('admin.plans.index'))
        ->assertOk()
        ->assertSee('Cota atual: 4.096 MB')
        ->assertSee('Cota atual: 500 MB')
        ->assertSee('Este plano não envia arquivos');
});

<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Services\Documents\StorageUsage;
use App\Services\Plans\PlanManager;
use Illuminate\Support\Facades\Storage;

/*
| Cota de armazenamento na área "Minha conta": uso por empresa, alertas por faixa e pedido de cota
| só do Admin com cota esgotada. Isolamento: cada empresa vê só o próprio uso (ADR-0003).
*/

const MB = 1048576;

beforeEach(function () {
    Storage::fake('local');
    $this->companyA = Company::factory()->create(['name' => 'Empresa A']);
    $this->companyB = Company::factory()->create(['name' => 'Empresa B']);
    app(PlanManager::class)->createManual($this->companyA, 'gold');
    app(PlanManager::class)->createManual($this->companyB, 'gold');
});

it('computes levels from integer thresholds', function (int $used, string $level) {
    expect(StorageUsage::levelFor($used, 500 * MB))->toBe($level);
})->with([
    'vazio' => [0, 'ok'],
    'logo abaixo de 80%' => [400 * MB - 1, 'ok'],
    'exatos 80%' => [400 * MB, 'warning'],
    'exatos 95%' => [475 * MB, 'critical'],
    'um byte antes da cota' => [500 * MB - 1, 'critical'],
    'exatos 100%' => [500 * MB, 'full'],
    'acima da cota (após downgrade)' => [600 * MB, 'full'],
]);

it('has no level without quota and caps the percentage at 100', function () {
    expect(StorageUsage::levelFor(10, 0))->toBe('none');
    expect(StorageUsage::percent(900 * MB, 500 * MB))->toBe(100);
    expect(StorageUsage::percent(125 * MB, 500 * MB))->toBe(25);
});

it('shows each company only its own usage on the storage tab', function () {
    Document::factory()->create(['company_id' => $this->companyA->id, 'size' => 100 * MB]);
    Document::factory()->create(['company_id' => $this->companyB->id, 'size' => 350 * MB]);

    $this->actingAs(companyAdminFor($this->companyA));

    $this->get(route('settings.storage.edit'))
        ->assertOk()
        ->assertSee('100 MB de 500 MB')
        ->assertDontSee('350');
});

it('shows the critical alert on the storage tab, and the request button only at 100%', function () {
    Document::factory()->create(['company_id' => $this->companyA->id, 'size' => 480 * MB]);

    $this->actingAs(companyAdminFor($this->companyA))
        ->get(route('settings.storage.edit'))
        ->assertOk()
        ->assertSee(__('storage.alerts.critical'))
        ->assertDontSee(__('storage.request.button'));
});

it('keeps the storage tab away from ordinary members', function () {
    $this->actingAs(memberFor($this->companyA))
        ->get(route('settings.storage.edit'))
        ->assertForbidden();
});

it('lets only the company admin request more quota, and only when the quota is full', function () {
    Document::factory()->create(['company_id' => $this->companyA->id, 'size' => 500 * MB]);

    $this->actingAs(memberFor($this->companyA))
        ->post(route('settings.storage.quota_request'))
        ->assertForbidden();

    $this->actingAs(companyAdminFor($this->companyA))
        ->get(route('settings.storage.edit'))
        ->assertSee(__('storage.request.button'));

    $this->actingAs(companyAdminFor($this->companyA))
        ->post(route('settings.storage.quota_request'))
        ->assertRedirect(route('settings.storage.edit'))
        ->assertSessionHasNoErrors();

    expect(AuditLog::query()->where('action', 'storage.quota_requested')->count())->toBe(1);
});

it('refuses a quota request while the company is below 100%', function () {
    Document::factory()->create(['company_id' => $this->companyA->id, 'size' => 100 * MB]);

    $this->actingAs(companyAdminFor($this->companyA))
        ->post(route('settings.storage.quota_request'))
        ->assertSessionHasErrors('quota');

    expect(AuditLog::query()->where('action', 'storage.quota_requested')->count())->toBe(0);
});

it('records a quota request only against the admin\'s own company, ignoring any company sent', function () {
    Document::factory()->create(['company_id' => $this->companyA->id, 'size' => 500 * MB]);
    Document::factory()->create(['company_id' => $this->companyB->id, 'size' => 500 * MB]);

    $this->actingAs(companyAdminFor($this->companyA))
        ->post(route('settings.storage.quota_request'), ['company_id' => $this->companyB->id, 'company' => $this->companyB->uuid])
        ->assertRedirect(route('settings.storage.edit'));

    $log = AuditLog::query()->where('action', 'storage.quota_requested')->sole();
    expect($log->subject_id)->toBe($this->companyA->id);
});

it('does not show company B usage to a company A admin even with the id in the URL', function () {
    Document::factory()->create(['company_id' => $this->companyB->id, 'size' => 480 * MB]);

    $this->actingAs(companyAdminFor($this->companyA))
        ->get(route('settings.storage.edit').'?company='.$this->companyB->uuid)
        ->assertOk()
        ->assertDontSee(__('storage.alerts.critical'))
        ->assertSee('0 MB de 500 MB');
});

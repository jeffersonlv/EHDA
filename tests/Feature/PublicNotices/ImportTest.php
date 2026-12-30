<?php

use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeItem;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Services\Addons\ModuleActivation;
use App\Services\PublicNotices\PublicNoticeImport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

/*
| Importação de licitação do PNCP para edital (ADR-0023, fase 1). Nada é gravado sem o formulário de edital.
*/

beforeEach(function () {
    Artisan::call('migrate:fresh', [
        '--database' => 'pncp',
        '--path' => 'database/migrations/pncp',
        '--force' => true,
    ]);
});

function importableNotice(array $attributes = []): PublicNotice
{
    return PublicNotice::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'pncp_control_number' => (string) Str::uuid(),
        'org_cnpj' => '11111111000111',
        'org_name' => 'PREFEITURA EXEMPLO',
        'uf' => 'SP',
        'modality_code' => 6,
        'modality_name' => 'Pregão - Eletrônico',
        'year' => 2026,
        'sequence' => random_int(1, 999999),
        'number' => '045/2026',
        'object' => 'Aquisição de material de limpeza',
        'unit_code' => '985214',
        'estimated_value' => 1000,
        'proposals_close_at' => CarbonImmutable::now()->addDays(5),
        'is_valid' => true,
        'pncp_url' => 'https://pncp.gov.br/app/editais/11111111000111/2026/1',
    ], $attributes));
}

it('prefills the tender form from the notice for an active company', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice();
    $admin = companyAdminFor($company);

    $this->actingAs($admin)
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => '']))
        ->assertOk()
        ->assertSee('045/2026')
        ->assertSee('Aquisição de material de limpeza')
        ->assertSee('name="pncp_control_number"', false)
        ->assertSee($notice->pncp_control_number, false);
});

it('redirects to the existing tender when the notice was already imported', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice();
    $admin = companyAdminFor($company);

    $existing = new Tender(['number' => 'X', 'object' => 'Y']);
    $existing->forceFill(['company_id' => $company->getKey(), 'public_body_id' => PublicBody::factory()->create(['company_id' => $company->getKey()])->getKey(), 'pncp_control_number' => $notice->pncp_control_number, 'status' => 'scheduled', 'uuid' => (string) Str::uuid(), 'session_at' => now()])->save();

    $this->actingAs($admin)
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid]))
        ->assertRedirect(route('tenders.show', $existing));
});

it('does not import for a company where the module is off (404)', function () {
    $company = Company::factory()->create();
    $notice = importableNotice();

    $this->actingAs(companyAdminFor($company))
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid]))
        ->assertNotFound();
});

it('keeps the duplicate check inside each company (A imported does not block B)', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $service = app(ModuleActivation::class);
    $service->set($a, 'public_notices', true, platformAdmin());
    $service->set($b, 'public_notices', true, platformAdmin());
    $notice = importableNotice();

    $existing = new Tender(['number' => 'X', 'object' => 'Y']);
    $existing->forceFill(['company_id' => $a->getKey(), 'public_body_id' => PublicBody::factory()->create(['company_id' => $a->getKey()])->getKey(), 'pncp_control_number' => $notice->pncp_control_number, 'status' => 'scheduled', 'uuid' => (string) Str::uuid(), 'session_at' => now()])->save();

    $this->actingAs(companyAdminFor($b))
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid]))
        ->assertOk();
});

it('saves the imported tender with the PNCP control number and blocks an unknown one', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice();
    $admin = companyAdminFor($company);
    $body = PublicBody::factory()->create(['company_id' => $company->getKey(), 'name' => 'Prefeitura Exemplo']);
    $product = Product::factory()->create(['company_id' => $company->getKey()]);

    $payload = tenderPayload($body, [$product], [
        'pncp_control_number' => $notice->pncp_control_number,
        'session_date' => now('America/Sao_Paulo')->addDays(10)->format('Y-m-d'),
    ]);

    $this->actingAs($admin)->post(route('tenders.store'), $payload)->assertSessionHasNoErrors();

    expect(Tender::query()->where('pncp_control_number', $notice->pncp_control_number)->exists())->toBeTrue();

    $this->actingAs($admin)
        ->post(route('tenders.store'), array_merge($payload, ['pncp_control_number' => 'inexistente', 'number' => 'PE 999']))
        ->assertSessionHasErrors('pncp_control_number');
});

it('shows the item choice first and leaves every item unchecked by default', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice();
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4', 'quantity' => 10, 'unit' => 'RESMA']);

    $this->actingAs(companyAdminFor($company))
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid]))
        ->assertOk()
        ->assertSee('Papel A4')
        ->assertDontSee('name="pncp_control_number"', false);
});

it('builds the chosen item rows from the PNCP items only', function () {
    $notice = importableNotice();
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4', 'quantity' => 10, 'unit' => 'RESMA']);
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 2, 'description' => 'Caneta', 'quantity' => 5, 'unit' => 'CX']);

    $rows = app(PublicNoticeImport::class)->rowsFor($notice->load('items'), ['2']);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['number'])->toBe(2)
        ->and($rows[0]['product'])->toBeNull()
        ->and($rows[0]['unit'])->toBe('CX');
});

it('brings the PNCP estimated unit price as the reference value of the chosen rows', function () {
    $notice = importableNotice();
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4', 'quantity' => 10, 'unit' => 'RESMA', 'estimated_unit_price' => 1234.5]);
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 2, 'description' => 'Caneta', 'quantity' => 5, 'unit' => 'CX']);

    $rows = app(PublicNoticeImport::class)->rowsFor($notice->load('items'), ['1', '2']);

    expect($rows[0]['reference_price'])->toBe('1.234,50')
        ->and($rows[1]['reference_price'])->toBeNull();
});

it('shows the reference value on the item choice when the PNCP has one', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice();
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4', 'quantity' => 10, 'unit' => 'RESMA', 'estimated_unit_price' => 12.5]);

    $this->actingAs(companyAdminFor($company))
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid]))
        ->assertOk()
        ->assertSee('Ref. R$ 12,50', false);
});

it('isolates the imported tenders: B saves the same notice and cannot open A\'s tender', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $service = app(ModuleActivation::class);
    $service->set($a, 'public_notices', true, platformAdmin());
    $service->set($b, 'public_notices', true, platformAdmin());
    $notice = importableNotice();
    $adminA = companyAdminFor($a);
    $adminB = companyAdminFor($b);
    $bodyA = PublicBody::factory()->create(['company_id' => $a->getKey()]);
    $productA = Product::factory()->create(['company_id' => $a->getKey()]);
    $bodyB = PublicBody::factory()->create(['company_id' => $b->getKey()]);
    $productB = Product::factory()->create(['company_id' => $b->getKey()]);

    $this->actingAs($adminA)->post(route('tenders.store'), tenderPayload($bodyA, [$productA], [
        'pncp_control_number' => $notice->pncp_control_number,
        'session_date' => now('America/Sao_Paulo')->addDays(10)->format('Y-m-d'),
    ]))->assertSessionHasNoErrors();

    $tenderA = Tender::withoutGlobalScopes()->where('company_id', $a->getKey())->firstOrFail();

    $this->actingAs($adminB)->post(route('tenders.store'), tenderPayload($bodyB, [$productB], [
        'pncp_control_number' => $notice->pncp_control_number,
        'session_date' => now('America/Sao_Paulo')->addDays(10)->format('Y-m-d'),
    ]))->assertSessionHasNoErrors();

    expect(Tender::withoutGlobalScopes()->where('pncp_control_number', $notice->pncp_control_number)->count())->toBe(2);

    $this->actingAs($adminB)->get(route('tenders.show', $tenderA))->assertNotFound();
});

it('brings the notice data and the chosen item rows into the form', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice(['object' => 'Aquisição de papel para o almoxarifado']);
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4', 'quantity' => 10, 'unit' => 'RESMA']);

    $html = $this->actingAs(companyAdminFor($company))
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => ['1']]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Aquisição de papel para o almoxarifado')
        ->and($html)->toContain('value="045/2026"')
        ->and($html)->toContain('name="items[0][number]"')
        ->and($html)->toContain('value="10"');
});

it('fills the session date and time from the notice on the import form', function () {
    $company = Company::factory()->create();
    $closeAt = CarbonImmutable::parse('2027-01-15 12:30:00', 'America/Sao_Paulo');
    $localTime = $closeAt->setTimezone($company->timezone())->format('H:i');
    $localDate = $closeAt->setTimezone($company->timezone())->format('Y-m-d');
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice(['proposals_close_at' => $closeAt->utc()]);

    $html = $this->actingAs(companyAdminFor($company))
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => '']))
        ->assertOk()
        ->getContent();

    preg_match('/name="session_time"[^>]*/', $html, $m);
    expect($html)->toContain('value="'.$localDate.'"')->and($m[0] ?? '')->toContain('value="'.$localTime.'"');
});

it('creates the products of unmatched PNCP items in the "Importados do PNCP" segment', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice();
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4 branco', 'quantity' => 10, 'unit' => 'RESMA']);
    $admin = companyAdminFor($company);
    $body = PublicBody::factory()->create(['company_id' => $company->getKey()]);

    $payload = tenderPayload($body, [], [
        'pncp_control_number' => $notice->pncp_control_number,
        'session_date' => now('America/Sao_Paulo')->addDays(10)->format('Y-m-d'),
        'items' => [['number' => 1, 'product' => null, 'quantity' => '10', 'unit' => 'RESMA']],
    ]);

    $this->actingAs($admin)->post(route('tenders.store'), $payload)->assertSessionHasNoErrors();

    $product = Product::query()->where('name', 'Papel A4 branco')->first();
    expect($product)->not->toBeNull()
        ->and($product->segment->name)->toBe('Importados do PNCP');
    expect(Tender::query()->where('pncp_control_number', $notice->pncp_control_number)->first()->items()->value('product_id'))->toBe($product->getKey());
});

it('builds the PNCP link from the control number and shows it on the imported tender', function () {
    expect(PublicNoticeImport::pncpUrl('11285282000137-1-000123/2026'))
        ->toBe('https://pncp.gov.br/app/editais/11285282000137/2026/123')
        ->and(PublicNoticeImport::pncpUrl('formato-inesperado'))->toBeNull();

    $company = Company::factory()->create();
    $tender = new Tender(['number' => 'X', 'object' => 'Y']);
    $tender->forceFill(['company_id' => $company->getKey(), 'public_body_id' => PublicBody::factory()->create(['company_id' => $company->getKey()])->getKey(), 'pncp_control_number' => '11285282000137-1-000123/2026', 'status' => 'scheduled', 'uuid' => (string) Str::uuid(), 'session_at' => now()])->save();

    $this->actingAs(companyAdminFor($company))
        ->get(route('tenders.show', $tender))
        ->assertOk()
        ->assertSee('https://pncp.gov.br/app/editais/11285282000137/2026/123', false);
});

it('shows one button to the PNCP attachments on the notice detail', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice();

    $this->actingAs(companyAdminFor($company))
        ->get(route('public-notices.show', $notice->uuid))
        ->assertOk()
        ->assertSee('Ver anexos no PNCP')
        ->assertSee($notice->pncp_url, false);
});

it('creates the public body from the notice when the company has none', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice(['org_cnpj' => '22333444000155', 'org_name' => 'FUNDACAO EXEMPLO', 'municipality' => 'Campo Grande']);
    $admin = companyAdminFor($company);
    $product = Product::factory()->create(['company_id' => $company->getKey()]);
    $payload = tenderPayload(PublicBody::factory()->make(['company_id' => $company->getKey()]), [$product], [
        'public_body' => '',
        'pncp_control_number' => $notice->pncp_control_number,
        'session_date' => now('America/Sao_Paulo')->addDays(10)->format('Y-m-d'),
    ]);

    $this->actingAs($admin)->post(route('tenders.store'), $payload)->assertSessionHasNoErrors();

    $body = PublicBody::query()->where('cnpj', '22333444000155')->first();
    expect($body)->not->toBeNull()
        ->and($body->name)->toBe('FUNDACAO EXEMPLO')
        ->and($body->city)->toBe('Campo Grande');
});

it('reuses the public body with the same CNPJ instead of creating a duplicate', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice(['org_cnpj' => '22333444000155']);
    $admin = companyAdminFor($company);
    $existing = PublicBody::factory()->create(['company_id' => $company->getKey(), 'name' => 'Nome antigo', 'cnpj' => '22333444000155']);
    $product = Product::factory()->create(['company_id' => $company->getKey()]);
    $payload = tenderPayload($existing, [$product], [
        'public_body' => '',
        'pncp_control_number' => $notice->pncp_control_number,
        'session_date' => now('America/Sao_Paulo')->addDays(10)->format('Y-m-d'),
    ]);

    $this->actingAs($admin)->post(route('tenders.store'), $payload)->assertSessionHasNoErrors();

    expect(PublicBody::query()->where('cnpj', '22333444000155')->count())->toBe(1)
        ->and(Tender::query()->where('pncp_control_number', $notice->pncp_control_number)->first()->public_body_id)->toBe($existing->getKey());
});

it('creates the public body with the PNCP sphere and power when importing a real-looking notice', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice([
        'org_cnpj' => '87613535000116',
        'org_name' => 'MUNICIPIO DE CARAZINHO',
        'org_sphere' => 'municipal',
        'org_power' => 'executivo',
        'uf' => 'RS',
        'municipality' => 'Carazinho',
    ]);
    $admin = companyAdminFor($company);
    $product = Product::factory()->create(['company_id' => $company->getKey()]);
    $payload = tenderPayload(PublicBody::factory()->make(['company_id' => $company->getKey()]), [$product], [
        'public_body' => '',
        'pncp_control_number' => $notice->pncp_control_number,
        'session_date' => now('America/Sao_Paulo')->addDays(10)->format('Y-m-d'),
    ]);

    $this->actingAs($admin)->post(route('tenders.store'), $payload)->assertSessionHasNoErrors();

    $body = PublicBody::query()->where('cnpj', '87613535000116')->first();
    expect($body)->not->toBeNull()
        ->and($body->sphere)->toBe('municipal')
        ->and($body->power)->toBe('executivo')
        ->and($body->company_id)->toBe($company->getKey());
});

it('preselects the company public body that matches the notice on the import form', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice(['org_cnpj' => '87613535000116', 'org_name' => 'MUNICIPIO DE CARAZINHO']);
    $body = PublicBody::factory()->create(['company_id' => $company->getKey(), 'cnpj' => '87613535000116', 'name' => 'Prefeitura de Carazinho']);
    $admin = companyAdminFor($company);

    $this->actingAs($admin)
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => '']))
        ->assertOk()
        ->assertSee('value="'.$body->uuid.'" selected', false);
});

it('warns that the notice body will be created when the company has none', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice(['org_cnpj' => '87613535000116', 'org_name' => 'MUNICIPIO DE CARAZINHO']);
    $admin = companyAdminFor($company);

    $this->actingAs($admin)
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => '']))
        ->assertOk()
        ->assertSee('ainda não está cadastrado', false)
        ->assertSee('MUNICIPIO DE CARAZINHO', false);
});

it('says the body already exists when the company has it', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice(['org_cnpj' => '87613535000116', 'org_name' => 'MUNICIPIO DE CARAZINHO']);
    PublicBody::factory()->create(['company_id' => $company->getKey(), 'cnpj' => '87613535000116', 'name' => 'Prefeitura de Carazinho']);
    $admin = companyAdminFor($company);

    $this->actingAs($admin)
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => '']))
        ->assertOk()
        ->assertSee('já cadastrado', false)
        ->assertDontSee('ainda não está cadastrado', false);
});

it('preselects an existing product with the same name on the import form and warns about new ones', function () {
    $company = Company::factory()->create();
    app(ModuleActivation::class)->set($company, 'public_notices', true, platformAdmin());
    $notice = importableNotice();
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 1, 'description' => 'Papel A4', 'quantity' => 10, 'unit' => 'RESMA']);
    PublicNoticeItem::query()->create(['public_notice_id' => $notice->id, 'number' => 2, 'description' => 'Caneta esferografica', 'quantity' => 5, 'unit' => 'CX']);
    $existing = Product::factory()->create(['company_id' => $company->getKey(), 'name' => 'Papel A4']);
    $admin = companyAdminFor($company);

    $html = $this->actingAs($admin)
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => ['1', '2']]))
        ->assertOk()
        ->getContent();

    expect($html)->toMatch('/<option value="'.$existing->uuid.'"[^>]*selected/');

    $this->actingAs($admin)
        ->get(route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => ['1', '2']]))
        ->assertSee('Produto', false)
        ->assertSee('já cadastrado', false)
        ->assertSee('será cadastrado ao salvar', false)
        ->assertSeeHtml('<strong>', false)
        ->assertDontSee('**', false);
});

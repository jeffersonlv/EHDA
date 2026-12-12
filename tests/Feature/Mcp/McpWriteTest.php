<?php

use App\Enums\TenderItemResult;
use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\Company;
use App\Models\McpToken;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use App\Services\Permissions\PermissionManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

require_once __DIR__.'/McpHelpers.php';

/*
| A04c fase 2: escrita em duas etapas (prévia e confirmação), token de escrita, permissões na confirmação,
| isolamento entre empresas, financeiro do pós-venda e resumo do painel.
*/

function writeToken(User $user): string
{
    return app(McpTokenService::class)->issue($user, 'Escrita', CarbonImmutable::now('UTC')->addDay(), 'write')['plain'];
}

function previewOf($response): string
{
    return json_decode($response->json('result.content.0.text'), true)['preview_id'];
}

function supplierArgs(string $cnpj = '11.222.333/0001-81'): array
{
    return ['name' => 'Fornecedor Novo', 'legal_name' => 'Fornecedor Novo LTDA', 'cnpj' => $cnpj];
}

it('hides the write tools and confirm_action from a read-only token', function () {
    $company = iaCompany();
    $read = issuedToken(companyAdminFor($company));

    $names = collect(rpc($read, 'tools/list')->json('result.tools'))->pluck('name')->all();

    expect($names)->not->toContain('create_supplier', 'answer_quote', 'create_commitment_note', 'create_tender', 'confirm_action')
        ->and($names)->toContain('post_sale_margins', 'dashboard_summary');
});

it('refuses writes from a read-only token and writes nothing', function () {
    $company = iaCompany();
    $read = issuedToken(companyAdminFor($company));

    $response = toolCall($read, 'create_supplier', supplierArgs());

    expect($response->json('result.isError'))->toBeTrue()
        ->and($response->json('result.content.0.text'))->toContain('somente leitura')
        ->and(Supplier::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('shows a preview first and writes only after confirmation, once', function () {
    $company = iaCompany();
    $admin = companyAdminFor($company);
    $token = writeToken($admin);

    $preview = toolCall($token, 'create_supplier', supplierArgs());
    $previewId = previewOf($preview);

    expect(json_decode($preview->json('result.content.0.text'), true)['status'])->toBe('previa')
        ->and(Supplier::query()->withoutGlobalScope('company')->count())->toBe(0);

    $confirmed = rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
    expect($confirmed->json('result.isError'))->toBeFalse()
        ->and(Supplier::query()->withoutGlobalScope('company')->where('company_id', $company->getKey())->where('cnpj', '11222333000181')->exists())->toBeTrue();

    $again = rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
    expect($again->json('result.isError'))->toBeTrue()
        ->and(Supplier::query()->withoutGlobalScope('company')->count())->toBe(1);
});

it('refuses a preview confirmed by another token or user, and an expired one', function () {
    $company = iaCompany();
    $admin = companyAdminFor($company);
    $operator = memberFor($company, 'admin');
    $token = writeToken($admin);
    $otherToken = writeToken($operator);

    $previewId = previewOf(toolCall($token, 'create_supplier', supplierArgs()));

    $byOther = rpc($otherToken, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
    expect($byOther->json('result.isError'))->toBeTrue()
        ->and(Supplier::query()->withoutGlobalScope('company')->count())->toBe(0);

    $expiredId = previewOf(toolCall($token, 'create_supplier', supplierArgs('12.345.678/0001-95')));
    Cache::forget('mcp-pending:'.$expiredId);

    expect(rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $expiredId]])->json('result.isError'))->toBeTrue();
});

it('re-checks the permission at confirmation time', function () {
    $company = iaCompany();
    $user = userWithPermissions($company, ['suppliers' => ['create']]);
    $token = writeToken($user);

    $previewId = previewOf(toolCall($token, 'create_supplier', supplierArgs()));
    app(PermissionManager::class)->syncRolePermissions($user->role, []);

    $confirmed = rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);

    expect($confirmed->json('result.isError'))->toBeTrue()
        ->and(Supplier::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('validates the CNPJ and refuses a duplicate in the same company only', function () {
    $company = iaCompany();
    $token = writeToken(companyAdminFor($company));
    $bad = toolCall($token, 'create_supplier', supplierArgs('11.222.333/0001-00'));
    expect($bad->json('result.isError'))->toBeTrue();

    Supplier::factory()->create(['company_id' => $company->getKey(), 'cnpj' => '11222333000181']);
    expect(toolCall($token, 'create_supplier', supplierArgs())->json('result.isError'))->toBeTrue();

    // Depois de uma requisição MCP o usuário fica autenticado no processo de teste: limpa antes de criar outra empresa.
    auth()->forgetGuards();
    // Outra empresa com o mesmo CNPJ não bloqueia esta empresa.
    $companyC = iaCompany();
    $tokenC = writeToken(companyAdminFor($companyC));
    auth()->forgetGuards();
    $otherCompany = iaCompany();
    Supplier::factory()->create(['company_id' => $otherCompany->getKey(), 'cnpj' => '11222333000181']);
    expect(toolCall($tokenC, 'create_supplier', supplierArgs())->json('result.isError'))->toBeFalse();
});

it('adds a contact only to a supplier of the token company', function () {
    $companyA = iaCompany();
    $companyB = iaCompany();
    $token = writeToken(companyAdminFor($companyA));
    $supplierB = Supplier::factory()->create(['company_id' => $companyB->getKey()]);

    $foreign = toolCall($token, 'add_supplier_contact', ['supplier' => $supplierB->uuid, 'name' => 'Ana']);
    expect($foreign->json('result.isError'))->toBeTrue()
        ->and(SupplierContact::query()->withoutGlobalScope('company')->count())->toBe(0);

    $supplierA = Supplier::factory()->create(['company_id' => $companyA->getKey()]);
    $previewId = previewOf(toolCall($token, 'add_supplier_contact', ['supplier' => $supplierA->uuid, 'name' => 'Ana', 'email' => 'ana@exemplo.com']));
    rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]])->assertOk();

    expect(SupplierContact::query()->withoutGlobalScope('company')->where('supplier_id', $supplierA->getKey())->where('name', 'Ana')->exists())->toBeTrue();
});

it('answers a pending quote once and refuses another company quote', function () {
    $companyA = iaCompany();
    $companyB = iaCompany();
    $token = writeToken(companyAdminFor($companyA));
    $worldB = quoteWorldFor($companyB, 'B');
    $worldA = quoteWorldFor($companyA, 'A');

    expect(toolCall($token, 'answer_quote', ['quote' => $worldB['quote']->uuid, 'price' => '11.80', 'lead_time_days' => 7])->json('result.isError'))->toBeTrue();

    $previewId = previewOf(toolCall($token, 'answer_quote', ['quote' => $worldA['quote']->uuid, 'price' => '11.80', 'lead_time_days' => 7, 'freight' => '180.00']));
    rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]])->assertOk();

    $quote = Quote::query()->withoutGlobalScope('company')->find($worldA['quote']->getKey());
    expect($quote->isAnswered())->toBeTrue()
        ->and((string) $quote->price)->toBe('11.80')
        ->and(Quote::query()->withoutGlobalScope('company')->find($worldB['quote']->getKey())->isAnswered())->toBeFalse();

    expect(toolCall($token, 'answer_quote', ['quote' => $worldA['quote']->uuid, 'price' => '12.00', 'lead_time_days' => 7])->json('result.isError'))->toBeTrue();
});

it('creates a commitment note only with items of the same tender', function () {
    $company = iaCompany();
    $token = writeToken(companyAdminFor($company));
    $tender = tenderFor($company, 2);
    $otherTender = tenderFor($company, 1);
    // Empenho só sai de item adjudicado: marca os itens como vencidos antes.
    TenderItem::query()->withoutGlobalScope('company')->where('tender_id', $tender->getKey())->update(['result' => TenderItemResult::Won->value, 'awarded_unit_price' => '10.00', 'awarded_total' => '100.00']);
    $items = TenderItem::query()->withoutGlobalScope('company')->where('tender_id', $tender->getKey())->orderBy('number')->pluck('uuid')->all();

    $wrong = toolCall($token, 'create_commitment_note', [
        'tender' => $tender->uuid, 'number' => 'NE-1', 'issued_at' => '2026-12-01',
        'items' => [['tender_item' => TenderItem::query()->withoutGlobalScope('company')->where('tender_id', $otherTender->getKey())->value('uuid'), 'quantity' => '1', 'unit_price' => '10.00']],
    ]);
    expect($wrong->json('result.isError'))->toBeTrue();

    $previewId = previewOf(toolCall($token, 'create_commitment_note', [
        'tender' => $tender->uuid, 'number' => 'NE-1', 'issued_at' => '2026-12-01',
        'items' => [['tender_item' => $items[0], 'quantity' => '1.000', 'unit_price' => '10.00']],
    ]));
    $confirmed = rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
    expect($confirmed->json('result.isError'))->toBeFalse();

    expect(CommitmentNote::query()->withoutGlobalScope('company')->where('number', 'NE-1')->where('company_id', $company->getKey())->exists())->toBeTrue();
});

it('keeps margins behind both the post-sale and financial permissions', function () {
    $company = iaCompany();
    $tender = tenderFor($company, 1);
    $onlyPostSale = userWithPermissions($company, ['post_sale' => ['view']]);
    $both = userWithPermissions($company, ['post_sale' => ['view'], 'financials' => ['view']]);

    $denied = toolCall(issuedToken($onlyPostSale), 'post_sale_margins', ['tender' => $tender->uuid]);
    expect($denied->json('result.isError'))->toBeTrue();

    $allowed = toolCall(issuedToken($both), 'post_sale_margins', ['tender' => $tender->uuid]);
    expect($allowed->json('result.isError'))->toBeFalse()
        ->and(json_decode($allowed->json('result.content.0.text'), true)['dados'])->toHaveKeys(['tender', 'lines', 'consolidated']);
});

it('returns the dashboard summary with the same cards the user sees', function () {
    $company = iaCompany();
    $plain = issuedToken(companyAdminFor($company));

    $response = toolCall($plain, 'dashboard_summary');
    $data = json_decode($response->json('result.content.0.text'), true)['dados'];

    expect($response->json('result.isError'))->toBeFalse()
        ->and($data)->toHaveKeys(['today', 'cards', 'alerts'])
        ->and($data['cards'])->not->toBeEmpty()
        ->and(json_encode($data))->not->toContain('href');
});

it('audits the preview and the confirmation without the token', function () {
    $company = iaCompany();
    $token = writeToken(companyAdminFor($company));

    $previewId = previewOf(toolCall($token, 'create_supplier', supplierArgs()));
    rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]])->assertOk();

    $stages = AuditLog::where('action', 'mcp.call')->get()->pluck('meta.stage')->filter()->values()->all();
    expect($stages)->toContain('preview', 'confirm')
        ->and(json_encode(AuditLog::where('action', 'mcp.call')->get()->pluck('meta')))->not->toContain($token);
});

it('stores the write permission chosen at token creation', function () {
    $company = iaCompany();
    $admin = companyAdminFor($company);

    $this->actingAs($admin)->post(route('settings.mcp.store'), ['name' => 'Com escrita', 'lifetime_days' => 30, 'allow_write' => '1'])->assertRedirect();
    $this->actingAs($admin)->post(route('settings.mcp.store'), ['name' => 'Só leitura', 'lifetime_days' => 30])->assertRedirect();

    expect(McpToken::query()->withoutGlobalScope('company')->orderBy('id')->pluck('ability')->all())->toBe(['write', 'read']);
});

function tenderArgs(string $publicBody, string $product, array $overrides = []): array
{
    return array_merge([
        'public_body' => $publicBody,
        'number' => 'PE 045/2026',
        'uasg' => '123456',
        'session_date' => CarbonImmutable::now('UTC')->addDays(10)->format('Y-m-d'),
        'session_time' => '10:00',
        'object' => 'Aquisição de galões',
        'items' => [['number' => 1, 'product' => $product, 'quantity' => '2.500']],
    ], $overrides);
}

it('creates a tender with items only after the preview is confirmed, once', function () {
    $company = iaCompany();
    $admin = companyAdminFor($company);
    $token = writeToken($admin);
    $body = PublicBody::factory()->create(['company_id' => $company->getKey()]);
    $product = Product::factory()->create(['company_id' => $company->getKey()]);

    $preview = toolCall($token, 'create_tender', tenderArgs($body->uuid, $product->uuid));
    $previewId = previewOf($preview);

    expect(json_decode($preview->json('result.content.0.text'), true)['status'])->toBe('previa')
        ->and(Tender::query()->withoutGlobalScope('company')->count())->toBe(0);

    $confirmed = rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
    expect($confirmed->json('result.isError'))->toBeFalse();

    $tender = Tender::query()->withoutGlobalScope('company')->where('company_id', $company->getKey())->where('number', 'PE 045/2026')->first();
    expect($tender)->not->toBeNull()
        ->and($tender->created_by)->toBe($admin->getKey())
        ->and($tender->items()->withoutGlobalScope('company')->count())->toBe(1);

    $again = rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
    expect($again->json('result.isError'))->toBeTrue()
        ->and(Tender::query()->withoutGlobalScope('company')->count())->toBe(1);
});

it('refuses a tender with a public body, or a product, of another company', function () {
    $company = iaCompany();
    $other = Company::factory()->create();
    $token = writeToken(companyAdminFor($company));
    $foreignBody = PublicBody::factory()->create(['company_id' => $other->getKey()]);
    $ownProduct = Product::factory()->create(['company_id' => $company->getKey()]);
    $foreignProduct = Product::factory()->create(['company_id' => $other->getKey()]);
    $ownBody = PublicBody::factory()->create(['company_id' => $company->getKey()]);

    expect(toolCall($token, 'create_tender', tenderArgs($foreignBody->uuid, $ownProduct->uuid))->json('result.isError'))->toBeTrue()
        ->and(toolCall($token, 'create_tender', tenderArgs($ownBody->uuid, $foreignProduct->uuid))->json('result.isError'))->toBeTrue()
        ->and(Tender::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('refuses a past session and a duplicate number in the same public body', function () {
    $company = iaCompany();
    $token = writeToken(companyAdminFor($company));
    $body = PublicBody::factory()->create(['company_id' => $company->getKey()]);
    $product = Product::factory()->create(['company_id' => $company->getKey()]);

    $past = toolCall($token, 'create_tender', tenderArgs($body->uuid, $product->uuid, ['session_date' => '2020-01-10']));
    expect($past->json('result.isError'))->toBeTrue();

    Tender::factory()->forPublicBody($body)->create(['number' => 'PE 045/2026']);
    $duplicate = toolCall($token, 'create_tender', tenderArgs($body->uuid, $product->uuid));
    expect($duplicate->json('result.isError'))->toBeTrue()
        ->and(Tender::query()->withoutGlobalScope('company')->where('number', 'PE 045/2026')->count())->toBe(1);
});

it('refuses a confirmation while another request holds the preview lock, and keeps the preview for the next try', function () {
    $company = iaCompany();
    $admin = companyAdminFor($company);
    $token = writeToken($admin);

    $previewId = previewOf(toolCall($token, 'create_supplier', supplierArgs()));

    $held = Cache::lock('mcp-confirm-lock:'.$previewId, 10);
    expect($held->get())->toBeTrue();

    $blocked = rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
    expect($blocked->json('result.isError'))->toBeTrue()
        ->and(Cache::has('mcp-pending:'.$previewId))->toBeTrue()
        ->and(Supplier::query()->withoutGlobalScope('company')->count())->toBe(0);

    $held->release();

    $confirmed = rpc($token, 'tools/call', ['name' => 'confirm_action', 'arguments' => ['preview_id' => $previewId]]);
    expect($confirmed->json('result.isError'))->toBeFalse()
        ->and(Cache::has('mcp-pending:'.$previewId))->toBeFalse()
        ->and(Supplier::query()->withoutGlobalScope('company')->count())->toBe(1);
});

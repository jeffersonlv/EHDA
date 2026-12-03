<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Services\Documents\DocumentStorage;
use App\Services\Permissions\PermissionManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
| Rebase do M2 sobre o M1 aceito: regras que o M1 passou a exigir, aplicadas a Editais.
|
| - SEC1-01: dado de outro módulo (órgão, produto, documento geral) só com "Ver" naquele módulo,
|   nas telas e no CSV; filtros dependentes descartados de toda a entrada (R-01, ForgetsInput).
| - SEC1-02/S-01: envio de documento específico do edital conta na cota, com a trava.
| - QA1-02: export/download/upload pelos limitadores nomeados do M1.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->body = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Prefeitura Sigilosa']);
    $this->otherBody = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Câmara Aberta']);
    $this->product = Product::factory()->create(['company_id' => $this->company->id, 'name' => 'Papel Reservado', 'unit' => 'cx']);
    $this->otherProduct = Product::factory()->create(['company_id' => $this->company->id, 'name' => 'Caneta Trocada', 'unit' => 'un']);
    $this->tender = Tender::factory()->forPublicBody($this->body)->create(['number' => 'PE 777/2026', 'uasg' => '987654', 'object' => 'Objeto visível']);
    $this->item = TenderItem::factory()->forTender($this->tender)->create(['number' => 1, 'product_id' => $this->product->id, 'quantity' => '10', 'unit' => 'cx']);
    $this->other = Tender::factory()->forPublicBody($this->otherBody)->create(['number' => 'PE 888/2026']);
});

/**
 * Envia $data pela origem pedida (query string, formulário ou JSON), como no R-01 do M1.
 */
function m2SendThrough(string $source, string $method, string $uri, array $data): TestResponse
{
    return match ($source) {
        'query' => test()->call($method, $uri.'?'.http_build_query($data)),
        'form' => $method === 'GET'
            ? test()->call($method, $uri, [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], http_build_query($data))
            : test()->call($method, $uri, $data, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded']),
        'json' => test()->call($method, $uri, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'text/html'], json_encode($data)),
    };
}

/**
 * Gerente (tudo liberado) com "Ver" negado nos módulos pedidos (ajuste individual, ADR-0012).
 */
function m2DenyView(Company $company, Module ...$modules)
{
    $user = memberFor($company, 'manager');

    foreach ($modules as $module) {
        app(PermissionManager::class)->setOverride($user, $module, PermissionAction::View, PermissionEffect::Deny);
    }

    return $user;
}

it('hides the public body name (the UASG belongs to the tender and stays) on the list, detail, documents and clarifications without View on public bodies', function () {
    $user = m2DenyView($this->company, Module::PublicBodies);
    $this->actingAs($user);

    foreach ([route('tenders.index'), route('tenders.show', $this->tender), route('tenders.documents.index', $this->tender), route('tenders.clarifications', $this->tender), route('tenders.edit', $this->tender)] as $url) {
        $this->get($url)->assertOk()->assertDontSee('Prefeitura Sigilosa')->assertDontSee('Câmara Aberta');
    }

    $this->get(route('tenders.index'))->assertSee('PE 777/2026')->assertDontSee('id="public_body"', false);
    $this->get(route('tenders.show', $this->tender))->assertSee('Órgão oculto')->assertSee('UASG 987654');
});

it('shows the public body with View on public bodies', function () {
    $this->actingAs(memberFor($this->company, 'manager'));

    $this->get(route('tenders.index'))->assertSee('Prefeitura Sigilosa')->assertSee('id="public_body"', false);
    $this->get(route('tenders.show', $this->tender))->assertSee('Prefeitura Sigilosa')->assertSee('987654');
});

it('drops the public body filter and the public body search without View on public bodies (list and export, any input source)', function (string $source) {
    $user = m2DenyView($this->company, Module::PublicBodies);
    $this->actingAs($user);

    m2SendThrough($source, 'GET', route('tenders.index'), ['public_body' => $this->otherBody->uuid])->assertOk()->assertSee('PE 777/2026');
    // GET não lê corpo de formulário: a busca só chega pela query e pelo JSON.
    if ($source !== 'form') {
        m2SendThrough($source, 'GET', route('tenders.index'), ['q' => 'Sigilosa'])->assertOk()->assertDontSee('PE 777/2026');
    }

    $csv = m2SendThrough($source, 'GET', route('tenders.export'), ['public_body' => $this->otherBody->uuid])->streamedContent();
    expect($csv)->toContain('PE 777/2026')
        ->and(AuditLog::query()->where('action', 'tenders.exported')->latest('id')->firstOrFail()->meta['filters'])->toBe([]);
})->with(['query', 'form', 'json']);

it('applies the public body filter and search with View on public bodies', function () {
    $this->actingAs(memberFor($this->company, 'manager'));

    $this->get(route('tenders.index', ['public_body' => $this->otherBody->uuid]))->assertSee('PE 888/2026')->assertDontSee('PE 777/2026');
    $this->get(route('tenders.index', ['q' => 'Sigilosa']))->assertSee('PE 777/2026')->assertDontSee('PE 888/2026');
});

it('drops the public body column (not the UASG) from the CSV without View on public bodies', function () {
    $hidden = m2DenyView($this->company, Module::PublicBodies);
    $csv = $this->actingAs($hidden)->get(route('tenders.export'))->streamedContent();
    $header = str_getcsv(strtok(ltrim($csv, "\u{FEFF}"), "\n"), ';');

    expect($csv)->not->toContain('Prefeitura Sigilosa')->toContain('987654')
        ->and($header)->not->toContain('Órgão')->toContain('UASG')
        ->and(count(str_getcsv(explode("\n", trim($csv))[1], ';')))->toBe(count($header));

    $full = $this->actingAs(memberFor($this->company, 'manager'))->get(route('tenders.export'))->streamedContent();
    expect($full)->toContain('Prefeitura Sigilosa')->toContain('987654');
});

it('keeps the saved public body on update and refuses to create without View on public bodies', function (string $source) {
    $user = m2DenyView($this->company, Module::PublicBodies);
    $this->actingAs($user);

    $payload = tenderPayload($this->otherBody, [['uuid' => $this->item->uuid, 'number' => 1, 'product' => $this->product->uuid, 'quantity' => '10', 'unit' => 'cx']], ['number' => 'PE 777/2026']);
    m2SendThrough($source, 'PUT', route('tenders.update', $this->tender), $payload)->assertRedirect(route('tenders.show', $this->tender));
    expect($this->tender->fresh()->public_body_id)->toBe($this->body->id);

    $create = tenderPayload($this->otherBody, [$this->product], ['number' => 'PE 999/2026']);
    m2SendThrough($source, 'POST', route('tenders.store'), $create)->assertSessionHasErrors(['public_body' => __('tenders.validation.public_body_hidden')]);
    expect(Tender::query()->where('number', 'PE 999/2026')->exists())->toBeFalse();
})->with(['form', 'json']);

it('hides item products on the detail and the form without View on products', function () {
    $user = m2DenyView($this->company, Module::Products);
    $this->actingAs($user);

    $this->get(route('tenders.show', $this->tender))->assertOk()->assertDontSee('Papel Reservado')->assertSee('Produto oculto')->assertDontSee(route('tenders.edit', $this->tender).'#items', false);
    $this->get(route('tenders.edit', $this->tender))->assertOk()->assertDontSee('Papel Reservado')->assertDontSee('Caneta Trocada')
        ->assertDontSee($this->product->uuid)->assertDontSee(__('tenders.items.add'));

    $this->actingAs(memberFor($this->company, 'manager'))->get(route('tenders.show', $this->tender))->assertSee('Papel Reservado');
});

it('keeps the saved product of existing items and refuses new items without View on products', function (string $source) {
    $user = m2DenyView($this->company, Module::Products);
    $this->actingAs($user);

    $rows = [['uuid' => $this->item->uuid, 'number' => 1, 'product' => $this->otherProduct->uuid, 'quantity' => '12', 'unit' => 'cx']];
    m2SendThrough($source, 'PUT', route('tenders.update', $this->tender), tenderPayload($this->body, $rows, ['number' => 'PE 777/2026']))
        ->assertSessionHasNoErrors();
    expect($this->item->fresh()->product_id)->toBe($this->product->id)
        ->and((float) $this->item->fresh()->quantity)->toBe(12.0);

    $rows[] = ['number' => 2, 'product' => $this->otherProduct->uuid, 'quantity' => '1', 'unit' => 'un'];
    m2SendThrough($source, 'PUT', route('tenders.update', $this->tender), tenderPayload($this->body, $rows, ['number' => 'PE 777/2026']))
        ->assertSessionHasErrors(['items.1.product' => __('tenders.validation.product_hidden')]);
    expect($this->tender->items()->count())->toBe(1);
})->with(['form', 'json']);

it('hides the date of the last tender on public bodies without View on tenders', function () {
    $user = m2DenyView($this->company, Module::Tenders);
    $this->actingAs($user)->get(route('public-bodies.index'))->assertOk()->assertDontSee(__('tenders.public_bodies.last_tender'));

    $this->actingAs(memberFor($this->company, 'manager'))->get(route('public-bodies.index'))->assertSee(__('tenders.public_bodies.last_tender'));
});

it('counts specific tender documents in the company quota and refuses an upload above it (SEC1-02)', function () {
    config(['ehda.documents.company_quota_mb' => 1]);
    Document::factory()->create(['company_id' => $this->company->id, 'size' => 1024 * 1024 - 100]);
    $admin = companyAdminFor($this->company);

    $this->actingAs($admin)->post(route('tenders.documents.store', $this->tender), ['type' => 'notice', 'file' => fakePdf('edital.pdf')])
        ->assertSessionHasErrors(['file' => __('documents.quota_exceeded', ['quota' => 1])]);

    expect($this->tender->documents()->count())->toBe(0)
        ->and(count(Storage::disk('local')->allFiles('companies/'.$this->company->uuid.'/documents')))->toBe(1);
});

it('rechecks the quota of a specific tender document inside the locked transaction (S-01)', function () {
    config(['ehda.documents.company_quota_mb' => 1]);
    $company = $this->company;

    app()->bind(DocumentStorage::class, fn ($app) => new class($app->make(AuditLogger::class), $app->make(DeletionGuard::class), $company) extends DocumentStorage
    {
        public function __construct(AuditLogger $audit, DeletionGuard $guard, private readonly Company $company)
        {
            parent::__construct($audit, $guard);
        }

        public function store(UploadedFile $file, Company $company, string $folder = 'documents', string $extension = 'pdf'): array
        {
            $stored = parent::store($file, $company, $folder, $extension);
            Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Concorrente', 'size' => 1024 * 1024 - 100]);

            return $stored;
        }
    });

    $this->actingAs(companyAdminFor($this->company))->post(route('tenders.documents.store', $this->tender), ['type' => 'notice', 'file' => fakePdf()])
        ->assertSessionHasErrors('file');

    expect($this->tender->documents()->count())->toBe(0)
        ->and(count(Storage::disk('local')->allFiles('companies/'.$this->company->uuid.'/documents')))->toBe(1);
});

it('uses the named M1 limiters on tender export, upload and download', function () {
    $expected = [
        'tenders.export' => 'throttle:exports',
        'tenders.documents.store' => 'throttle:document-uploads',
        'tenders.documents.download' => 'throttle:downloads',
    ];

    foreach ($expected as $name => $limiter) {
        expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain($limiter);
    }
});

it('scopes the nested tender document bindings (SEC1-07)', function () {
    $route = Route::getRoutes()->getByName('tenders.documents.destroy');
    expect($route->enforcesScopedBindings())->toBeTrue();

    $foreign = Document::factory()->create(['company_id' => $this->company->id, 'tender_id' => $this->other->id]);
    $this->actingAs(companyAdminFor($this->company))
        ->get(route('tenders.documents.download', [$this->tender, $foreign]))->assertNotFound();
});

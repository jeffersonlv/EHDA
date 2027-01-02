<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Document;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Models\KanbanSubtask;
use App\Models\PriceSimulation;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\SupportTicket;
use App\Models\Tender;
use App\Services\Mcp\McpTokenService;
use App\Services\Permissions\PermissionManager;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| QA (M1): isolamento A × B por VARREDURA de rotas (não por inventário fixo).
|
| Toda rota registrada cujo parâmetro é um model com BelongsToCompany entra sozinha:
| uma rota nova do M1 (ou de módulos futuros) com model de empresa é testada sem
| ninguém lembrar de acrescentá-la.
*/

/**
 * Rotas com ao menos um parâmetro que é model de empresa: [nome, método, [param => classe]].
 *
 * @return list<array{0: string, 1: string, 2: array<string, class-string<Model>>}>
 */
function m1qaCompanyModelRoutes(): array
{
    $routes = [];

    /** @var RoutingRoute $route */
    foreach (Route::getRoutes()->getRoutes() as $route) {
        // /admin/companies/{company}/roles/... (ADR-0016) tem o próprio teste de isolamento (CompanyMaintenanceTest).
        if ($route->getName() === null || str_starts_with($route->uri(), '_test') || str_starts_with($route->getName(), 'admin.companies.roles.')) {
            continue;
        }

        $params = [];

        foreach ($route->signatureParameters(['subClass' => Model::class]) as $parameter) {
            $class = $parameter->getType()?->getName();

            if ($class !== null && in_array(BelongsToCompany::class, class_uses_recursive($class), true)) {
                $params[$parameter->getName()] = $class;
            }
        }

        if ($params !== []) {
            $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
            $routes[] = [$route->getName(), $method, $params];
        }
    }

    return $routes;
}

function m1qaBody($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

beforeEach(function () {
    Storage::fake('local');

    $this->companyA = Company::factory()->create(['name' => 'Alvorada Comércio']);
    $this->companyB = Company::factory()->create(['name' => 'Boa Vista Suprimentos']);
    $this->a = cadastrosFor($this->companyA, 'Alfa');
    $this->b = cadastrosFor($this->companyB, 'Bravo');

    // Catálogo do fornecedor entra na varredura (rotas com {supplier} e {item}).
    $this->a['catalogItem'] = catalogLinkFor($this->companyA, $this->a['supplier']);
    $this->b['catalogItem'] = catalogLinkFor($this->companyB, $this->b['supplier']);

    // M2: editais entram na varredura (rotas com {tender}).
    $this->a['tender'] = tenderFor($this->companyA, 1, ['number' => 'PE Alfa 001/2026']);
    $this->b['tender'] = tenderFor($this->companyB, 1, ['number' => 'PE Bravo 001/2026']);

    // M3: orçamentos entram na varredura (rotas com {quote}).
    $this->a['quote'] = Quote::factory()->for($this->a['product'])->forSupplier($this->a['supplier'], $this->a['contact'])->create();
    $this->b['quote'] = Quote::factory()->for($this->b['product'])->forSupplier($this->b['supplier'], $this->b['contact'])->create();
    // M4: simulações entram na varredura (rotas com {simulation}).
    $this->a['simulation'] = PriceSimulation::factory()->standalone()->create(['company_id' => $this->companyA->id]);
    $this->b['simulation'] = PriceSimulation::factory()->standalone()->create(['company_id' => $this->companyB->id]);
    // M5a: notas de empenho entram na varredura (rotas com {commitmentNote}).
    $this->a['commitmentNote'] = CommitmentNote::factory()->forTender($this->a['tender'])->create();
    $this->b['commitmentNote'] = CommitmentNote::factory()->forTender($this->b['tender'])->create();
    // M5b: itens de empenho entram na varredura (rotas de compra com {commitmentNoteItem}).
    $this->a['commitmentNoteItem'] = CommitmentNoteItem::factory()->forNote($this->a['commitmentNote'])->create();
    $this->b['commitmentNoteItem'] = CommitmentNoteItem::factory()->forNote($this->b['commitmentNote'])->create();
    // M6b: perfis entram na varredura (rotas de Configurações com {role}).
    $this->a['role'] = Role::factory()->create(['company_id' => $this->companyA->id, 'name' => 'Perfil Alfa']);
    $this->b['role'] = Role::factory()->create(['company_id' => $this->companyB->id, 'name' => 'Perfil Bravo']);
    // A04c: tokens do MCP entram na varredura (rota de revogação com {token}).
    $this->a['mcpToken'] = app(McpTokenService::class)->issue(memberFor($this->companyA), 'Token A', CarbonImmutable::now('UTC')->addDay())['token'];
    $this->b['mcpToken'] = app(McpTokenService::class)->issue(memberFor($this->companyB), 'Token B', CarbonImmutable::now('UTC')->addDay())['token'];
    // ADR-0030: quadro, coluna, cartão e subtarefa do Kanban entram na varredura, com o módulo ligado nas duas empresas.
    foreach (['a' => $this->companyA, 'b' => $this->companyB] as $side => $company) {
        $board = kanbanBoardFor($company, ['Cartão '.$side]);
        $card = KanbanCard::query()->forCompany($company)->firstOrFail();
        $subtask = new KanbanSubtask(['title' => 'Passo '.$side]);
        $subtask->forceFill(['company_id' => $company->id, 'kanban_card_id' => $card->id])->save();
        $this->{$side} += ['board' => $board, 'column' => KanbanColumn::query()->forCompany($company)->firstOrFail(), 'card' => $card, 'subtask' => $subtask];
    }
    // ADR-0028: chamados entram na varredura (rotas com {ticket}).
    $this->a['ticket'] = SupportTicket::factory()->by(memberFor($this->companyA))->create();
    $this->b['ticket'] = SupportTicket::factory()->by(memberFor($this->companyB))->create();
    // A varredura toca todas as rotas de exportação (mais que 10 por minuto, o limite de produção).
    config(['ehda.rate_limits.exports_per_minute' => 1000]);

    // Registro de B por classe de model (para a varredura).
    $this->bByClass = collect($this->b)->mapWithKeys(fn (Model $m) => [$m::class => $m])->all();
    $this->aByClass = collect($this->a)->mapWithKeys(fn (Model $m) => [$m::class => $m])->all();
});

it('finds every parameterized M1 route by scanning (sanity of the sweep)', function () {
    $names = collect(m1qaCompanyModelRoutes())->pluck(0)->sort()->values()->all();

    expect($names)->toContain(
        'public-bodies.edit', 'public-bodies.update', 'public-bodies.destroy',
        'products.edit', 'products.update', 'products.destroy',
        'segments.edit', 'segments.update', 'segments.destroy',
        'suppliers.show', 'suppliers.update', 'suppliers.destroy',
        'documents.edit', 'documents.update', 'documents.destroy', 'documents.download',
    );

    // Todos os parâmetros encontrados têm registro de teste das duas empresas.
    foreach (m1qaCompanyModelRoutes() as [, , $params]) {
        foreach ($params as $class) {
            expect($this->bByClass)->toHaveKey($class);
        }
    }
});

it('answers 404 (never 403/200) for a record of company B on every scanned route, whatever the permissions of A', function (string $who) {
    $user = match ($who) {
        'admin' => companyAdminFor($this->companyA),
        'manager' => memberFor($this->companyA, 'manager'),
        'operator' => memberFor($this->companyA, 'operator'),
        'no permissions' => userWithPermissions($this->companyA, []),
        'deny view override' => (function () {
            $user = memberFor($this->companyA, 'manager');
            foreach ([Module::PublicBodies, Module::Products, Module::Suppliers, Module::Documents] as $module) {
                app(PermissionManager::class)->setOverride($user, $module, PermissionAction::View, PermissionEffect::Deny);
            }

            return $user;
        })(),
    };

    foreach (m1qaCompanyModelRoutes() as [$name, $method, $params]) {
        $args = collect($params)->map(fn (string $class) => $this->bByClass[$class])->all();

        foreach ([false, true] as $json) {
            $payload = ['name' => 'Invadido', 'cnpj' => '11222333000181', 'type' => 'other'];
            $response = $json
                ? $this->actingAs($user)->json($method, route($name, $args), $payload)
                : $this->actingAs($user)->call($method, route($name, $args), $payload);

            expect($response->getStatusCode())->toBe(404, "{$method} {$name} as {$who} (json: ".($json ? 'yes' : 'no').')');
        }
    }

    foreach ($this->b as $record) {
        $fresh = $record::withoutGlobalScopes()->find($record->id);
        $label = match (true) {
            $record instanceof CommitmentNoteItem => 'unit_price',
            $record instanceof Tender, $record instanceof Quote, $record instanceof CommitmentNote => 'number',
            $record instanceof KanbanCard, $record instanceof KanbanSubtask => 'title',
            $record instanceof SupportTicket => 'subject',
            default => 'name',
        };
        expect($fresh)->not->toBeNull()->and($fresh->{$label})->toBe($record->{$label});
    }
    Storage::disk('local')->assertExists($this->b['document']->path);
})->with(['admin', 'manager', 'operator', 'no permissions', 'deny view override']);

it('never shows company B data on any GET route, including the parameterized ones opened with records of A', function () {
    $adminA = companyAdminFor($this->companyA);
    $needles = [
        'Órgão Bravo', 'Segmento Bravo', 'Produto Bravo', 'Fornecedor Bravo', 'Razão Bravo', 'Contato Bravo', 'Documento Bravo', 'Boa Vista', $this->companyB->uuid,
        $this->b['supplier']->cnpj, $this->b['supplier']->formattedCnpj(),
        $this->b['product']->uuid, $this->b['supplier']->uuid, $this->b['segment']->uuid, $this->b['contact']->uuid, $this->b['document']->uuid,
        'PE Bravo', $this->b['tender']->uuid, 'Perfil Bravo', $this->b['role']->uuid,
    ];

    $uris = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true) || str_starts_with($route->uri(), '_test') || str_starts_with($route->uri(), 'storage')) {
            continue;
        }

        if (! str_contains($route->uri(), '{')) {
            $uris[] = '/'.ltrim($route->uri(), '/');

            continue;
        }

        $params = collect($route->signatureParameters(['subClass' => Model::class]))
            ->mapWithKeys(fn ($p) => [$p->getName() => $this->aByClass[$p->getType()?->getName()] ?? null]);

        if ($params->isNotEmpty() && $params->every(fn ($v) => $v !== null)) {
            $uris[] = route($route->getName(), $params->all(), false);
        }
    }

    // Filtros com UUIDs da B e busca pelo nome da B também não podem vazar (o UUID
    // digitado pode voltar ecoado nos links; por isso ali só os nomes contam).
    $filtered = [];
    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        $filtered[] = route("{$prefix}.index", ['q' => 'Bravo', 'segment' => $this->b['segment']->uuid], false);
        $filtered[] = route("{$prefix}.export", ['q' => 'a', 'product' => $this->b['product']->uuid], false);
        $filtered[] = route("{$prefix}.index", ['segment' => $this->b['segment']->uuid, 'product' => $this->b['product']->uuid], false);
    }

    expect($uris)->toContain(route('suppliers.show', $this->a['supplier'], false), route('documents.download', $this->a['document'], false));

    foreach ($uris as $uri) {
        $response = $this->actingAs($adminA)->followingRedirects()->get($uri);
        expect($response->getStatusCode())->toBeLessThan(500, $uri);

        $content = m1qaBody($response);

        foreach ($needles as $needle) {
            expect(str_contains($content, $needle))->toBeFalse("{$uri} contains '{$needle}'");
        }
    }

    foreach ($filtered as $uri) {
        $response = $this->actingAs($adminA)->followingRedirects()->get($uri);
        expect($response->getStatusCode())->toBe(200, $uri);
        $content = m1qaBody($response);

        foreach (array_slice($needles, 0, 9) as $needle) {
            expect(str_contains($content, $needle))->toBeFalse("{$uri} contains '{$needle}'");
        }
    }
});

it('counts only company A records in segment counters, supplier counts and the menu badge', function () {
    // B: muitos documentos vencidos e produtos no segmento da B, para o número aparecer se vazar.
    Document::factory()->count(5)->expired()->create(['company_id' => $this->companyB->id]);
    Product::factory()->count(3)->inSegment($this->b['segment'])->create();
    $this->b['supplier']->products()->syncWithoutDetaching(Product::withoutGlobalScopes()->where('company_id', $this->companyB->id)->pluck('id'));
    Document::factory()->expired()->create(['company_id' => $this->companyA->id, 'name' => 'Vencido A']);

    $adminA = companyAdminFor($this->companyA);

    $this->actingAs($adminA)->get(route('documents.index'))
        ->assertOk()
        ->assertSeeText('1 documento vencido');

    $html = $this->actingAs($adminA)->get(route('dashboard'))->getContent();
    preg_match_all('/<span class="nav-badge">\s*(\d+)\s*<\/span>/', $html, $badges);
    // A: 1 vencido (o documento padrão do cadastrosFor vence em 120 dias).
    expect($badges[1])->not->toBeEmpty()->each->toBe('1');

    $products = $this->actingAs($adminA)->get(route('products.index'))->assertOk();
    $products->assertDontSeeText('Segmento Bravo');
    // Coluna "Fornec." do produto A conta só o fornecedor A.
    expect($this->a['product']->suppliers()->count())->toBe(1);
});

it('does not link a product of A to a supplier of B through a contact uuid or product uuid sent in the supplier form', function () {
    $adminA = companyAdminFor($this->companyA);
    $supplierA = $this->a['supplier'];

    $this->actingAs($adminA)->put(route('suppliers.update', $supplierA), [
        'name' => $supplierA->name, 'legal_name' => $supplierA->legal_name, 'cnpj' => $supplierA->cnpj,
        'contacts_sync' => 1,
        'contacts' => [['uuid' => $this->b['contact']->uuid, 'name' => 'Sequestro', 'email' => 'x@example.com']],
        'primary_contact' => 0,
        'products_sync' => 1,
        'product_uuids' => [$this->b['product']->uuid],
    ])->assertSessionHasErrors(['contacts.0.uuid', 'product_uuids.0']);

    $contactB = SupplierContact::withoutGlobalScopes()->findOrFail($this->b['contact']->id);
    expect($contactB->name)->toBe('Contato Bravo')
        ->and($contactB->supplier_id)->toBe($this->b['supplier']->id)
        ->and(SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplierA->id)->pluck('name')->all())->toBe(['Contato Alfa'])
        ->and(DB::table('product_supplier')->where('supplier_id', $supplierA->id)->pluck('product_id')->all())->toBe([$this->a['product']->id]);
});

it('keeps product_supplier pairs inside one company after every write path', function () {
    $adminA = companyAdminFor($this->companyA);
    $productA = $this->a['product'];

    $this->actingAs($adminA)->put(route('products.update', $productA), [
        'name' => $productA->name, 'type' => 'product', 'segment' => $this->a['segment']->uuid,
        'suppliers_sync' => 1, 'supplier_uuids' => [$this->a['supplier']->uuid, $this->b['supplier']->uuid],
    ])->assertSessionHasErrors('supplier_uuids.1');

    $mixed = DB::table('product_supplier')
        ->join('products', 'products.id', '=', 'product_supplier.product_id')
        ->join('suppliers', 'suppliers.id', '=', 'product_supplier.supplier_id')
        ->whereColumn('products.company_id', '!=', 'suppliers.company_id')
        ->count();

    expect($mixed)->toBe(0);
});

it('serves the download of A only from the folder of A, even if the row of A points to the file of B', function () {
    $adminA = companyAdminFor($this->companyA);
    $docA = $this->a['document'];
    DB::table('documents')->where('id', $docA->id)->update(['path' => $this->b['document']->path]);

    $this->actingAs($adminA)->get(route('documents.download', $docA))->assertNotFound();

    DB::table('documents')->where('id', $docA->id)->update(['path' => $this->companyA->storagePath().'/documents/../../'.$this->companyB->uuid.'/documents/x.pdf']);
    $this->actingAs($adminA)->get(route('documents.download', $docA))->assertNotFound();
});

it('keeps the supplier form of A free of products of B in the picker and the product form free of suppliers of B', function () {
    $adminA = companyAdminFor($this->companyA);

    $this->actingAs($adminA)->get(route('suppliers.show', $this->a['supplier']))->assertOk()
        ->assertDontSee('Produto Bravo')->assertDontSee($this->b['product']->uuid);
    $this->actingAs($adminA)->get(route('suppliers.create'))->assertOk()
        ->assertDontSee('Produto Bravo');
    $this->actingAs($adminA)->get(route('products.edit', $this->a['product']))->assertOk()
        ->assertDontSee('Fornecedor Bravo')->assertDontSee($this->b['supplier']->uuid);
    $this->actingAs($adminA)->get(route('products.create'))->assertOk()
        ->assertDontSee('Fornecedor Bravo')->assertDontSee('Segmento Bravo');
});

it('requires a login for every M1 route (guest → login, never data)', function () {
    foreach (m1qaCompanyModelRoutes() as [$name, $method, $params]) {
        $args = collect($params)->map(fn (string $class) => $this->aByClass[$class])->all();
        $this->call($method, route($name, $args))->assertRedirect(route('login'));
        $this->json($method, route($name, $args))->assertUnauthorized();
    }

    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        $this->get(route("{$prefix}.index"))->assertRedirect(route('login'));
        $this->get(route("{$prefix}.export"))->assertRedirect(route('login'));
    }
});

it('does not resolve a supplier, product or document of A by numeric id or by uuid in another case', function () {
    $adminA = companyAdminFor($this->companyA);

    $this->actingAs($adminA)->get('/suppliers/'.$this->a['supplier']->id)->assertNotFound();
    $this->actingAs($adminA)->get('/products/'.$this->a['product']->id.'/edit')->assertNotFound();
    $this->actingAs($adminA)->get('/documents/'.$this->a['document']->id.'/download')->assertNotFound();
    $this->actingAs($adminA)->get('/suppliers/'.strtoupper($this->b['supplier']->uuid))->assertNotFound();
});

it('keeps Supplier and SupplierContact of company B out of the A queries even through relations', function () {
    $this->actingAs(companyAdminFor($this->companyA));

    expect(Supplier::query()->pluck('name')->all())->toBe(['Fornecedor Alfa'])
        ->and(SupplierContact::query()->pluck('name')->all())->toBe(['Contato Alfa'])
        ->and(Document::query()->pluck('name')->all())->toBe(['Documento Alfa']);
});

<?php

use App\Enums\TenderItemResult;
use App\Models\Company;
use App\Models\Document;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Quote;
use App\Models\Role;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierCatalogItem;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\DefaultRoles;
use App\Services\Permissions\PermissionManager;
use Database\Seeders\DemoPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Usuário de empresa com um perfil padrão ('admin', 'manager' ou 'operator').
 * Crie todos os registros de outras empresas ANTES de actingAs(): com usuário
 * autenticado, a trait BelongsToCompany recusa gravar em outra empresa.
 */
function memberFor(?Company $company = null, string $role = 'operator', array $attributes = []): User
{
    $company ??= Company::factory()->create();

    return User::factory()->withRole(roleOf($company, $role))->create($attributes);
}

function companyAdminFor(?Company $company = null, array $attributes = []): User
{
    return memberFor($company, 'admin', $attributes);
}

function platformAdmin(array $attributes = []): User
{
    return User::factory()->platformAdmin()->create($attributes);
}

function roleOf(Company $company, string $role): Role
{
    return DefaultRoles::find($company, $role) ?? throw new RuntimeException("Perfil padrão {$role} ausente.");
}

/**
 * Usuário de empresa com um perfil próprio que só tem a matriz informada (ADR-0012),
 * ex.: ['suppliers' => ['view', 'update']]. "Ver" é ligado pelo normalize().
 *
 * @param  array<string, list<string>>  $matrix
 */
function userWithPermissions(Company $company, array $matrix): User
{
    $role = Role::factory()->create(['company_id' => $company->id]);
    app(PermissionManager::class)->syncRolePermissions($role, $matrix);

    return User::factory()->withRole($role)->create();
}

/**
 * PDF mínimo válido como upload (passa em finfo + "%PDF-").
 */
function fakePdf(string $name = 'certidao.pdf', string $title = 'Documento'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, DemoPdf::make($title));
}

/**
 * Item de catálogo (link) de um fornecedor, sem usuário logado (crie antes do actingAs()).
 */
function catalogLinkFor(Company $company, Supplier $supplier, string $name = 'Catálogo'): SupplierCatalogItem
{
    $item = new SupplierCatalogItem(['kind' => SupplierCatalogItem::KIND_LINK, 'name' => $name, 'url' => 'https://exemplo.com.br/catalogo']);
    $item->company_id = $company->id;
    $item->supplier_id = $supplier->id;
    $item->save();

    return $item;
}

/**
 * Cadastros completos do M1 numa empresa (sem usuário logado: crie antes do actingAs()).
 *
 * @return array{publicBody: PublicBody, segment: Segment, product: Product, supplier: Supplier, contact: SupplierContact, document: Document}
 */
function cadastrosFor(Company $company, string $label): array
{
    $segment = Segment::factory()->create(['company_id' => $company->id, 'name' => "Segmento {$label}"]);
    $product = Product::factory()->inSegment($segment)->create(['name' => "Produto {$label}"]);
    $supplier = Supplier::factory()->create(['company_id' => $company->id, 'name' => "Fornecedor {$label}", 'legal_name' => "Razão {$label} Ltda"]);
    $contact = SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id, 'name' => "Contato {$label}"]);
    $supplier->products()->attach($product->id);

    return [
        'publicBody' => PublicBody::factory()->create(['company_id' => $company->id, 'name' => "Órgão {$label}"]),
        'segment' => $segment,
        'product' => $product,
        'supplier' => $supplier,
        'contact' => $contact,
        'document' => Document::factory()->create(['company_id' => $company->id, 'name' => "Documento {$label}"]),
    ];
}

/**
 * Corpo do formulário de edital (M2). $products: lista de produtos (um item por produto,
 * quantidade 10) ou linhas prontas de items[].
 *
 * @param  list<Product|array<string, mixed>>  $items
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tenderPayload(PublicBody $publicBody, array $items, array $overrides = []): array
{
    $rows = [];

    foreach (array_values($items) as $i => $item) {
        $rows[] = $item instanceof Product
            ? ['number' => $i + 1, 'product' => $item->uuid, 'quantity' => '10', 'unit' => '']
            : $item;
    }

    return array_merge([
        'public_body' => $publicBody->uuid,
        'number' => 'PE 045/2026',
        'uasg' => '985214',
        'session_date' => now('America/Sao_Paulo')->addDays(10)->format('Y-m-d'),
        'session_time' => '09:00',
        'portal' => 'Compras públicas (eletrônico)',
        'object' => 'Aquisição de material de limpeza',
        'items' => $rows,
    ], $overrides);
}

/**
 * Edital com itens numa empresa (sem usuário logado: crie antes do actingAs()).
 */
function tenderFor(Company $company, int $items = 2, array $attributes = []): Tender
{
    $publicBody = PublicBody::factory()->create(['company_id' => $company->id]);

    return Tender::factory()->forPublicBody($publicBody)->withItems($items)->create($attributes);
}

/**
 * Cadastros + edital com 1 item (400 galões do produto) + orçamento aguardando com PDF numa empresa
 * (M3). Sem usuário logado: crie antes do actingAs().
 *
 * @return array<string, mixed>
 */
function quoteWorldFor(Company $company, string $label): array
{
    $world = cadastrosFor($company, $label);
    $tender = Tender::factory()->forPublicBody($world['publicBody'])->create(['number' => "PE {$label}/2026", 'object' => "Objeto {$label}"]);
    $item = TenderItem::factory()->forTender($tender)->create(['number' => 1, 'product_id' => $world['product']->id, 'quantity' => '400.000', 'unit' => 'Galão']);
    $quote = Quote::factory()->forSupplier($world['supplier'], $world['contact'])->forTenderItem($item)->withAttachment("proposta-{$label}.pdf")->create();

    return $world + compact('tender', 'item', 'quote');
}

/**
 * Corpo válido de "Solicitar orçamento" para um mundo de quoteWorldFor().
 *
 * @param  array<string, mixed>  $world
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function quotePayload(Company $company, array $world, array $overrides = []): array
{
    return array_merge([
        'product' => $world['product']->uuid,
        'requested_at' => $company->today()->toDateString(),
        'reference_quantity' => '400',
        'suppliers' => [$world['supplier']->uuid],
        'contacts' => [$world['supplier']->uuid => $world['contact']->uuid],
    ], $overrides);
}

/**
 * Corpo válido de devolutiva.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function answerPayload(Company $company, array $overrides = []): array
{
    return array_merge([
        'price' => '11,80',
        'lead_time_days' => '7',
        'freight' => '180,00',
        'tax_pct' => '12',
        'answered_at' => $company->today()->toDateString(),
    ], $overrides);
}

/**
 * Corpo válido da calculadora (M4): o caso do protótipo (11,20 · frete total 320,00 · 8,5% · 15% · ref 17,90 · 400 un → 15,69).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function simulationPayload(array $overrides = []): array
{
    return array_merge([
        'cost' => '11,20', 'freight' => '320,00', 'tax_pct' => '8,5', 'margin_pct' => '15', 'reference_price' => '17,90', 'quantity' => '400',
    ], $overrides);
}

/**
 * Orçamento RESPONDIDO do mundo de quoteWorldFor() (11,20 · frete total 320,00 · tributo 12% · 400 un), M4.
 * Sem usuário logado: crie antes do actingAs().
 *
 * @param  array<string, mixed>  $world
 */
function answeredQuoteFor(array $world, string $price = '11.20', ?string $freight = '320.00'): Quote
{
    return Quote::factory()->forSupplier($world['supplier'], $world['contact'])->forTenderItem($world['item'])->answered($price, 10, $freight)->create();
}

/**
 * Pós-venda do M5a numa empresa: edital com sessão passada (pendente), item 1 e 2 vencidos
 * (600 × 46,00 e 1.200 × 17,50, como o PE 112 do protótipo) e item 3 perdido. Sem notas de empenho.
 * Crie antes do actingAs().
 *
 * @return array{tender: Tender, won1: TenderItem, won2: TenderItem, lost: TenderItem, product: Product, publicBody: PublicBody}
 */
function postSaleWorldFor(Company $company, string $label = 'A'): array
{
    $world = cadastrosFor($company, $label);
    $tender = Tender::factory()->forPublicBody($world['publicBody'])->pendingSession()->create(['number' => "PE 112{$label}/2026"]);
    $make = fn (int $number, string $quantity, ?string $price, $result) => TenderItem::factory()->forTender($tender)->result($result)
        ->create(['number' => $number, 'product_id' => Product::factory()->create(['company_id' => $company->id, 'name' => "Item {$label}-{$number}"])->id, 'quantity' => $quantity, 'unit' => 'Caixa']
            + ($price === null ? [] : ['awarded_unit_price' => $price, 'awarded_total' => number_format((float) $price * (float) $quantity, 2, '.', '')]));
    $won = TenderItemResult::Won;

    return [
        'tender' => $tender,
        'won1' => $make(1, '600.000', '46.00', $won),
        'won2' => $make(2, '1200.000', '17.50', $won),
        'lost' => $make(3, '50.000', null, TenderItemResult::Lost),
        'product' => $world['product'],
        'publicBody' => $world['publicBody'],
    ];
}

/**
 * Upload de teste a partir de um arquivo real em disco. O UploadedFile::fake() guarda o conteúdo em tmpfile(),
 * que no Windows não pode ser reaberto; o arquivo real evita isso.
 */
function realUpload(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upl');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, 'application/octet-stream', null, true);
}

/**
 * Quadro do Kanban (colunas "A fazer" e "Concluído") com o módulo ligado na empresa. Crie antes do actingAs().
 *
 * @param  list<string>  $cards  títulos na coluna "A fazer", em ordem
 * @param  array<string, mixed>  $attributes
 */
function kanbanBoardFor(Company $company, array $cards = [], array $attributes = []): KanbanBoard
{
    app(ModuleActivation::class)->set($company, 'kanban', true, platformAdmin());
    $board = KanbanBoard::factory()->create($attributes + ['company_id' => $company->id]);
    $column = KanbanColumn::query()->forCompany($company)->where('kanban_board_id', $board->id)->orderBy('position')->firstOrFail();

    foreach ($cards as $i => $title) {
        $card = new KanbanCard(['title' => $title]);
        $card->forceFill(['company_id' => $company->id, 'kanban_board_id' => $board->id, 'kanban_column_id' => $column->id, 'position' => $i + 1])->save();
    }

    return $board;
}

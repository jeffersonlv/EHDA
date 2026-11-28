<?php

use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Role;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Models\User;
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

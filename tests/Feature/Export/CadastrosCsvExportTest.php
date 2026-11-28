<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use Illuminate\Support\Facades\Storage;

/*
| M1 — exportação CSV (plano 5.6, D10): BOM, ";", cabeçalho pt-BR, filtros, CSV injection.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->other = Company::factory()->create();
    PublicBody::factory()->create(['company_id' => $this->other->id, 'name' => 'Órgão da outra']);
    $this->admin = companyAdminFor($this->company);
});

function csvRows(string $content): array
{
    expect($content)->toStartWith("\xEF\xBB\xBF");
    $handle = fopen('php://temp', 'w+');
    fwrite($handle, substr($content, 3));
    rewind($handle);
    $rows = [];
    while (($row = fgetcsv($handle, null, ';', '"', '')) !== false) {
        $rows[] = $row;
    }

    return $rows;
}

it('exports public bodies with headers, filters, company scope and audit', function () {
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Hospital Regional', 'buying_unit' => 'Diretoria', 'uasg' => '925590']);
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Câmara Municipal', 'uasg' => '927405']);

    $response = $this->actingAs($this->admin)->get(route('public-bodies.export', ['q' => 'hospital']))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;');

    $rows = csvRows($response->streamedContent());
    expect($rows)->toBe([['Órgão', 'Unidade compradora', 'UASG'], ['Hospital Regional', 'Diretoria', '925590']]);

    $log = AuditLog::query()->where('action', 'public_bodies.exported')->firstOrFail();
    expect($log->meta)->toBe(['filters' => ['q' => 'hospital'], 'rows' => 1])
        ->and($log->company_id)->toBe($this->company->id);
});

it('exports products, suppliers and documents with the planned columns', function () {
    $segment = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpeza']);
    $product = Product::factory()->inSegment($segment)->create(['name' => 'Detergente', 'unit' => 'Galão', 'description' => 'Desc', 'specification' => 'Spec']);
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Brilho', 'legal_name' => 'Brilho Ltda', 'cnpj' => '11222333000181']);
    SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id, 'name' => 'Carla', 'phone' => '(51) 3221-4410', 'mobile' => '(51) 99812-4410', 'email' => 'carla@x.com']);
    $supplier->products()->attach($product);
    Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Contrato social', 'type' => 'legal', 'original_name' => 'contrato.pdf', 'valid_until' => null]);

    $products = csvRows($this->actingAs($this->admin)->get(route('products.export'))->streamedContent());
    expect($products)->toBe([
        ['Nome', 'Tipo', 'Segmento', 'Unidade', 'Fornecedores', 'Descrição', 'Especificação'],
        ['Detergente', 'Produto', 'Limpeza', 'Galão', 'Brilho', 'Desc', 'Spec'],
    ]);

    $suppliers = csvRows($this->actingAs($this->admin)->get(route('suppliers.export'))->streamedContent());
    expect($suppliers[0])->toBe(['Nome fantasia', 'Razão social', 'CNPJ', 'Segmentos', 'Contato principal', 'Telefone', 'Celular/WhatsApp', 'E-mail', 'Produtos vinculados', 'Situação'])
        ->and($suppliers[1])->toBe(['Brilho', 'Brilho Ltda', '11.222.333/0001-81', 'Limpeza', 'Carla', '(51) 3221-4410', '(51) 99812-4410', 'carla@x.com', 'Detergente', 'Ativo']);

    $documents = csvRows($this->actingAs($this->admin)->get(route('documents.export'))->streamedContent());
    expect($documents)->toBe([
        ['Documento', 'Tipo', 'Arquivo', 'Validade', 'Situação'],
        ['Contrato social', 'Contrato social e atos', 'contrato.pdf', 'Indeterminada', 'Válido'],
    ]);

    expect(AuditLog::query()->whereIn('action', ['products.exported', 'suppliers.exported', 'documents.exported'])->count())->toBe(3);
});

it('neutralizes formulas and escapes separators, quotes and line breaks', function () {
    foreach (['=HYPERLINK("http://x","y")', '+1+1', '-2', '@SUM(A1)', "\t=1", '  =1', "a;b \"c\"\nd"] as $i => $name) {
        PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => $name, 'uasg' => sprintf('%06d', $i)]);
    }

    $content = $this->actingAs($this->admin)->get(route('public-bodies.export'))->streamedContent();
    $names = array_column(array_slice(csvRows($content), 1), 0);

    expect($names)->toContain("'=HYPERLINK(\"http://x\",\"y\")", "'+1+1", "'-2", "'@SUM(A1)", "'\t=1", "'  =1", "a;b \"c\"\nd");
    foreach ($names as $name) {
        expect(in_array(ltrim($name, ' ')[0] ?? '', ['=', '+', '-', '@', "\t"], true))->toBeFalse($name);
    }
});

it('answers 403 without export', function () {
    $viewer = userWithPermissions($this->company, ['public_bodies' => ['view'], 'documents' => ['view']]);

    $this->actingAs($viewer)->get(route('public-bodies.export'))->assertForbidden();
    $this->actingAs($viewer)->get(route('documents.export'))->assertForbidden();
});

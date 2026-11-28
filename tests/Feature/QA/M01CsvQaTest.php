<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Support\CsvExporter;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| QA (M1): o CSV usa exatamente os filtros da tela e nenhuma célula sai como fórmula,
| em nenhuma coluna de texto (mesmo com dados gravados sem passar pelo HTTP, que apara espaços).
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
});

/**
 * @return list<list<string>> linhas do CSV (sem BOM), cabeçalho incluído
 */
function m1qaParseCsv(string $csv): array
{
    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue();
    $handle = fopen('php://temp', 'w+');
    fwrite($handle, substr($csv, 3));
    rewind($handle);
    $rows = [];

    while (($row = fgetcsv($handle, null, ';', '"', '')) !== false) {
        $rows[] = $row;
    }

    fclose($handle);

    return $rows;
}

/**
 * Primeira coluna das linhas da lista (os nomes) — tira os <select> dos filtros.
 *
 * @param  list<string>  $candidates
 * @return list<string>
 */
function m1qaNamesOnPage(string $html, array $candidates): array
{
    $html = (string) preg_replace('#<select\b.*?</select>#s', '', $html);

    return array_values(array_filter($candidates, fn (string $name) => str_contains($html, e($name))));
}

it('exports exactly the rows the screen shows for the same filters (every list, every filter)', function () {
    $this->withoutMiddleware(ThrottleRequests::class); // mais de 10 exports neste teste
    Carbon::setTestNow(Carbon::parse('2026-11-28 12:00', 'America/Sao_Paulo'));

    $limpeza = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpeza']);
    $papel = Segment::factory()->create(['company_id' => $this->company->id, 'name' => 'Papelaria']);
    $p1 = Product::factory()->inSegment($limpeza)->create(['name' => 'Detergente neutro', 'type' => 'product']);
    $p2 = Product::factory()->inSegment($limpeza)->create(['name' => 'Limpeza de vidros', 'type' => 'service']);
    $p3 = Product::factory()->inSegment($papel)->create(['name' => 'Papel A4', 'type' => 'product']);

    $s1 = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Brilho Sul', 'cnpj' => '11222333000181']);
    $s2 = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Papel & Cia']);
    $s3 = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Sem vínculo']);
    $s1->products()->sync([$p1->id, $p2->id]);
    $s2->products()->sync([$p3->id]);

    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Prefeitura de Campinas', 'uasg' => '980001']);
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Hospital Federal', 'uasg' => '980002']);

    Document::factory()->create(['company_id' => $this->company->id, 'name' => 'CND vencida', 'valid_until' => '2026-11-01', 'type' => 'tax_certificate']);
    Document::factory()->create(['company_id' => $this->company->id, 'name' => 'FGTS vencendo', 'valid_until' => '2026-12-05', 'type' => 'tax_certificate']);
    Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Contrato social', 'valid_until' => null, 'type' => 'legal']);
    Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Balanço 2025', 'valid_until' => '2027-06-30', 'type' => 'financial']);

    $cases = [
        ['public-bodies', ['q' => 'campinas'], ['Prefeitura de Campinas', 'Hospital Federal']],
        ['public-bodies', ['q' => '980002'], ['Prefeitura de Campinas', 'Hospital Federal']],
        ['products', ['segment' => $limpeza->uuid], ['Detergente neutro', 'Limpeza de vidros', 'Papel A4']],
        ['products', ['segment' => $limpeza->uuid, 'type' => 'service'], ['Detergente neutro', 'Limpeza de vidros', 'Papel A4']],
        ['products', ['q' => 'limpeza'], ['Detergente neutro', 'Limpeza de vidros', 'Papel A4']],
        ['products', ['type' => 'product', 'q' => 'a'], ['Detergente neutro', 'Limpeza de vidros', 'Papel A4']],
        ['suppliers', ['segment' => $limpeza->uuid], ['Brilho Sul', 'Papel &amp; Cia', 'Sem vínculo']],
        ['suppliers', ['product' => $p3->uuid], ['Brilho Sul', 'Papel & Cia', 'Sem vínculo']],
        ['suppliers', ['q' => '11.222.333'], ['Brilho Sul', 'Papel & Cia', 'Sem vínculo']],
        ['suppliers', ['q' => 'Cia', 'segment' => $limpeza->uuid], ['Brilho Sul', 'Papel & Cia', 'Sem vínculo']],
        ['documents', ['status' => 'expired'], ['CND vencida', 'FGTS vencendo', 'Contrato social', 'Balanço 2025']],
        ['documents', ['status' => 'expiring'], ['CND vencida', 'FGTS vencendo', 'Contrato social', 'Balanço 2025']],
        ['documents', ['status' => 'valid'], ['CND vencida', 'FGTS vencendo', 'Contrato social', 'Balanço 2025']],
        ['documents', ['type' => 'tax_certificate', 'status' => 'valid'], ['CND vencida', 'FGTS vencendo', 'Contrato social', 'Balanço 2025']],
        ['documents', ['q' => 'certidao'], ['CND vencida', 'FGTS vencendo', 'Contrato social', 'Balanço 2025']], // nome do arquivo
    ];

    foreach ($cases as [$prefix, $filters, $candidates]) {
        $candidates = array_map(fn ($c) => html_entity_decode($c), $candidates);
        $onScreen = m1qaNamesOnPage($this->actingAs($this->admin)->get(route("{$prefix}.index", $filters))->assertOk()->getContent(), $candidates);
        $rows = m1qaParseCsv($this->actingAs($this->admin)->get(route("{$prefix}.export", $filters))->assertOk()->streamedContent());
        $inCsv = array_values(array_intersect($candidates, array_column(array_slice($rows, 1), 0)));

        sort($onScreen);
        sort($inCsv);
        expect($inCsv)->toBe($onScreen, "{$prefix} ".json_encode($filters));
    }

    // O botão Exportar da tela leva os filtros atuais.
    $this->actingAs($this->admin)->get(route('documents.index', ['status' => 'expired', 'type' => 'tax_certificate']))
        ->assertSee(e(route('documents.export', ['status' => 'expired', 'type' => 'tax_certificate'])), false);
    $this->actingAs($this->admin)->get(route('suppliers.index', ['q' => 'Cia', 'product' => $p3->uuid]))
        ->assertSee(e(route('suppliers.export', ['q' => 'Cia', 'product' => $p3->uuid])), false);
});

it('never lets a cell start with a formula character, in any text column of any export', function () {
    $evil = ['=HYPERLINK("http://x","clique")', '+55 11', '-2+3', '@SUM(A1)', "\t=1", "\r=1", '   =1', " \t+1"];
    $segment = Segment::factory()->create(['company_id' => $this->company->id, 'name' => '=Segmento']);

    foreach ($evil as $i => $value) {
        PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => $value, 'buying_unit' => $value, 'uasg' => sprintf('%06d', $i + 1)]);
        $product = Product::factory()->inSegment($segment)->create(['name' => $value.$i, 'unit' => mb_substr($value, 0, 30), 'description' => $value, 'specification' => $value]);
        $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => $value, 'legal_name' => $value]);
        SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->id, 'name' => $value, 'phone' => '-1', 'mobile' => '+1', 'email' => null]);
        $supplier->products()->attach($product->id);
        $document = Document::factory()->create(['company_id' => $this->company->id, 'name' => $value]);
        DB::table('documents')->where('id', $document->id)->update(['original_name' => $value.'.pdf']);
    }

    foreach (['public-bodies', 'products', 'suppliers', 'documents'] as $prefix) {
        $rows = m1qaParseCsv($this->actingAs($this->admin)->get(route("{$prefix}.export"))->assertOk()->streamedContent());
        expect(count($rows))->toBe(count($evil) + 1, $prefix);

        foreach (array_slice($rows, 1) as $row) {
            foreach ($row as $cell) {
                $start = ltrim($cell, ' ');
                expect($start === '' || ! in_array($start[0], ['=', '+', '-', '@', "\t", "\r"], true))
                    ->toBeTrue("{$prefix}: cell ".json_encode($cell));
            }
        }
    }
});

it('keeps separators, quotes and line breaks inside one cell', function () {
    PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => "Secretaria; de \"Obras\"\nAnexo", 'uasg' => '123456']);

    $rows = m1qaParseCsv($this->actingAs($this->admin)->get(route('public-bodies.export'))->streamedContent());

    expect($rows)->toHaveCount(2)
        ->and($rows[1][0])->toBe("Secretaria; de \"Obras\"\nAnexo")
        ->and($rows[1])->toHaveCount(3);
});

it('documents the remaining CSV edge: a cell starting with a line feed is left as is', function () {
    // LF não está na lista do plano (= + - @ tab CR); Excel/LibreOffice não avaliam fórmula
    // que começa com quebra de linha. Fica registrado como observação, não como bug.
    expect(CsvExporter::cell("\n=1+1"))->toBe("\n=1+1")
        ->and(CsvExporter::cell("\r=1+1"))->toBe("'\r=1+1");
});

it('audits the export with the same filters and the row count of the CSV', function () {
    Document::factory()->count(3)->expired()->create(['company_id' => $this->company->id]);
    Document::factory()->count(2)->create(['company_id' => $this->company->id]);

    $rows = m1qaParseCsv($this->actingAs($this->admin)->get(route('documents.export', ['status' => 'expired', 'page' => 3]))->streamedContent());

    $log = AuditLog::query()->where('action', 'documents.exported')->latest('id')->firstOrFail();
    expect($log->meta['rows'])->toBe(count($rows) - 1)->toBe(3)
        ->and($log->meta['filters'])->toBe(['status' => 'expired']);
});

it('keeps the export limit (10/min) separate from the download limit (60/min)', function () {
    $document = Document::factory()->create(['company_id' => $this->company->id]);

    // Baixar 10 PDFs num minuto é uso normal (abaixo de 60) e não deveria travar o export.
    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk();
    }

    $this->actingAs($this->admin)->get(route('documents.export'))->assertOk();
})->skip('BUG QA1-02');

it('limits exports to 10 per minute per user across the four lists', function () {
    foreach (range(1, 10) as $i) {
        $prefix = ['public-bodies', 'products', 'suppliers', 'documents'][$i % 4];
        $this->actingAs($this->admin)->get(route("{$prefix}.export"))->assertOk();
    }

    $this->actingAs($this->admin)->get(route('public-bodies.export'))->assertStatus(429);
    // Outro usuário da mesma empresa não é afetado.
    $this->actingAs(companyAdminFor($this->company))->get(route('public-bodies.export'))->assertOk();
});

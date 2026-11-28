<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;

/*
| M2 — exportação CSV (3.7) e auditoria (3.6).
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->company->updateSettings(['timezone' => 'America/Sao_Paulo']);
    $this->publicBody = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Prefeitura X', 'uasg' => '985214']);
    $this->admin = companyAdminFor($this->company);
});

it('exports the filtered list as CSV for Excel pt-BR with formulas neutralized and audits it', function () {
    Tender::factory()->forPublicBody($this->publicBody)->withItems(2)->create(['number' => '=HYPERLINK("http://x")', 'object' => '+cmd', 'session_at' => '2026-12-10 02:30:00']);
    Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE Outro', 'object' => 'Outro']);

    $response = $this->actingAs($this->admin)->get(route('tenders.export', ['q' => 'HYPERLINK', 'period' => 'all']))->assertOk();
    $csv = $response->streamedContent();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($csv)->toStartWith("\xEF\xBB\xBF".'Número;Órgão;UASG;Objeto;Portal/local;Sessão;Fuso;Situação;Itens')
        ->and($csv)->toContain("'=HYPERLINK")
        ->and($csv)->toContain("'+cmd")
        ->and($csv)->toContain('"09/12/2026 23:30";America/Sao_Paulo;Agendado;2;0;0')
        ->and($csv)->not->toContain('PE Outro');

    $log = AuditLog::where('action', 'tenders.exported')->sole();
    expect($log->meta['rows'])->toBe(1)->and($log->meta['filters'])->toBe(['q' => 'HYPERLINK', 'period' => 'all']);
});

it('audits create, update and delete of tenders and items with the right company, summarizing long texts', function () {
    $product = Product::factory()->create(['company_id' => $this->company->id]);

    $this->actingAs($this->admin)->post(route('tenders.store'), tenderPayload($this->publicBody, [$product], ['clarification' => 'Texto secreto']));
    $tender = Tender::query()->sole();
    $item = TenderItem::query()->sole();
    $local = $tender->session_at->setTimezone('America/Sao_Paulo');

    $this->actingAs($this->admin)->put(route('tenders.update', $tender), tenderPayload($this->publicBody, [
        ['uuid' => $item->uuid, 'number' => 1, 'product' => $product->uuid, 'quantity' => '20'],
    ], ['object' => 'Objeto novo', 'clarification' => 'Outro texto', 'session_date' => $local->format('Y-m-d'), 'session_time' => $local->format('H:i')]));
    $this->actingAs($this->admin)->delete(route('tenders.destroy', $tender));

    $actions = AuditLog::orderBy('id')->pluck('action')->all();
    expect($actions)->toContain('tenders.created', 'tender_items.created', 'tenders.updated', 'tender_items.updated', 'tenders.deleted')
        ->and(AuditLog::where('action', 'like', 'tender%')->pluck('company_id')->unique()->all())->toBe([$this->company->id]);

    $created = AuditLog::where('action', 'tenders.created')->sole();
    $updated = AuditLog::where('action', 'tenders.updated')->sole();
    expect($created->meta['attributes']['clarification'])->toBe('set')
        ->and($updated->meta['changes']['object'])->toBe('changed')
        ->and($updated->meta['changes']['clarification'])->toBe('changed')
        ->and(json_encode($updated->meta))->not->toContain('Outro texto');
});

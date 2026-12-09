<?php

use App\Enums\TenderItemResult;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| M2 — exclusão segura (tabela 2.8 do plano; atualiza a 2.9 do M1).
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->tender = tenderFor($this->company, 2);
    $this->general = Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Certidão Geral']);
    $this->specific = Document::factory()->create(['company_id' => $this->company->id, 'tender_id' => $this->tender->id]);
    $this->tender->generalDocuments()->attach($this->general->id, ['company_id' => $this->company->id]);
    $this->admin = companyAdminFor($this->company);
});

it('blocks deleting a tender with an informed result and audits the attempt', function () {
    TenderItem::withoutGlobalScopes()->where('tender_id', $this->tender->id)->limit(1)->update(['result' => TenderItemResult::Won->value]);

    $this->actingAs($this->admin)->from(route('tenders.show', $this->tender))->delete(route('tenders.destroy', $this->tender))
        ->assertRedirect(route('tenders.show', $this->tender))
        ->assertSessionHas('error', 'Edital com resultado informado não pode ser excluído.');

    expect(Tender::withoutGlobalScopes()->find($this->tender->id))->not->toBeNull()
        ->and(TenderItem::withoutGlobalScopes()->where('tender_id', $this->tender->id)->count())->toBe(2)
        ->and(AuditLog::where('action', 'tenders.delete_blocked')->count())->toBe(1);
    Storage::disk('local')->assertExists($this->specific->path);
});

it('deletes a tender without results with its items, links and specific files, keeping general documents', function () {
    $this->actingAs($this->admin)->delete(route('tenders.destroy', $this->tender))->assertRedirect(route('tenders.index'));

    expect(Tender::withoutGlobalScopes()->find($this->tender->id))->toBeNull()
        ->and(TenderItem::withoutGlobalScopes()->where('tender_id', $this->tender->id)->count())->toBe(0)
        ->and(DB::table('document_tender')->count())->toBe(0)
        ->and(Document::withoutGlobalScopes()->find($this->specific->id))->toBeNull()
        ->and(Document::withoutGlobalScopes()->find($this->general->id))->not->toBeNull()
        ->and(AuditLog::where('action', 'tenders.deleted')->count())->toBe(1);
    Storage::disk('local')->assertMissing($this->specific->path);
    Storage::disk('local')->assertExists($this->general->path);
});

it('blocks deleting a public body with tenders, a product in items and an attached general document', function () {
    $publicBody = PublicBody::withoutGlobalScopes()->find($this->tender->public_body_id);
    $product = Product::withoutGlobalScopes()->find(TenderItem::withoutGlobalScopes()->where('tender_id', $this->tender->id)->value('product_id'));

    $this->actingAs($this->admin)->delete(route('public-bodies.destroy', $publicBody))->assertSessionHas('error', 'Este órgão tem 1 edital.');
    $this->actingAs($this->admin)->delete(route('products.destroy', $product))->assertSessionHas('error', 'Usado em itens de 1 edital.');
    $this->actingAs($this->admin)->delete(route('documents.destroy', $this->general))->assertSessionHas('error', 'Anexado a 1 edital. Desvincule nos editais ou use Substituir.');

    expect(PublicBody::withoutGlobalScopes()->find($publicBody->id))->not->toBeNull()
        ->and(Product::withoutGlobalScopes()->find($product->id))->not->toBeNull()
        ->and(Document::withoutGlobalScopes()->find($this->general->id))->not->toBeNull();

    // Depois de desvincular, o documento geral sai.
    $this->actingAs($this->admin)->delete(route('tenders.documents.detach', [$this->tender, $this->general]));
    $this->actingAs($this->admin)->delete(route('documents.destroy', $this->general))->assertSessionHas('undo');
    expect(Document::withoutGlobalScopes()->withTrashed()->find($this->general->id)->trashed())->toBeTrue();
});

it('has restrict foreign keys as a safety net against direct deletes', function (string $table, string $key) {
    $ids = [
        'public_bodies' => $this->tender->public_body_id,
        'products' => TenderItem::withoutGlobalScopes()->where('tender_id', $this->tender->id)->value('product_id'),
        'documents' => $this->general->id,
        'tenders' => $this->tender->id,
    ];

    expect(fn () => DB::table($table)->where('id', $ids[$key])->delete())->toThrow(QueryException::class);
})->with([
    'public body with tender' => ['public_bodies', 'public_bodies'],
    'product in item' => ['products', 'products'],
    'attached general document' => ['documents', 'documents'],
    'tender with specific document' => ['tenders', 'tenders'],
]);

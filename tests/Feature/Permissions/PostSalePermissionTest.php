<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Product;
use App\Services\Permissions\PermissionManager;
use Database\Factories\CommitmentNoteFactory;

/*
| M5a — permissões (ADR-0012, plano 3.4/5.3): "Resultado e pós-venda" cruza com "Editais".
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->note = CommitmentNoteFactory::new()->forTender($this->tender)->create(['number' => 'NE-1']);
    CommitmentNoteItem::factory()->forNote($this->note)->create(['tender_item_id' => $this->w['won1']->id, 'quantity' => '10.000', 'unit_price' => '46.00']);
});

function m5Matrix(array $matrix)
{
    return userWithPermissions(test()->company, $matrix);
}

/** Rota => [método, corpo, ação exigida em "Resultado e pós-venda"]. */
function m5Actions($test): array
{
    $t = $test->tender;

    return [
        'results.show' => ['GET', route('tenders.results.show', $t), 'view'],
        'post-sale.show' => ['GET', route('tenders.post-sale.show', $t), 'view'],
        'results.edit' => ['GET', route('tenders.results.edit', $t), 'update'],
        'notes.create' => ['GET', route('tenders.commitment-notes.create', $t), 'create'],
        'notes.edit' => ['GET', route('tenders.commitment-notes.edit', [$t, $test->note]), 'update'],
        'notes.destroy' => ['DELETE', route('tenders.commitment-notes.destroy', [$t, $test->note]), 'delete'],
    ];
}

it('maps each route to the right action of the post-sale module (403 without it, allowed with it)', function () {
    foreach (['view', 'create', 'update', 'delete'] as $granted) {
        $user = m5Matrix(['tenders' => ['view'], 'post_sale' => [$granted]]);

        foreach (m5Actions($this) as $name => [$method, $url, $needed]) {
            $response = $this->actingAs($user)->call($method, $url);
            // "Ver" é implícito: qualquer ação liga o Ver.
            $allowed = $needed === $granted || $needed === 'view';

            if ($allowed) {
                expect($response->getStatusCode())->not->toBe(403, "{$name} com {$granted}");
            } else {
                $response->assertForbidden();
            }
        }
    }
});

it('needs View in Tenders and View in post-sale to see the tabs and the screens, and neither alone is enough', function () {
    $onlyTenders = m5Matrix(['tenders' => ['view']]);
    $onlyPostSale = m5Matrix(['post_sale' => ['view']]);

    foreach ([$onlyTenders, $onlyPostSale] as $user) {
        $this->actingAs($user)->get(route('tenders.results.show', $this->tender))->assertForbidden();
        $this->actingAs($user)->get(route('tenders.post-sale.show', $this->tender))->assertForbidden();
    }

    $this->actingAs($onlyTenders)->get(route('tenders.show', $this->tender))->assertOk()
        ->assertDontSee(route('tenders.results.show', $this->tender), false)->assertDontSee(route('tenders.post-sale.show', $this->tender), false)
        ->assertDontSee(__('tenders.header.inform_result'));

    $both = m5Matrix(['tenders' => ['view'], 'post_sale' => ['view']]);
    $this->actingAs($both)->get(route('tenders.show', $this->tender))->assertOk()
        ->assertSee(route('tenders.results.show', $this->tender), false)->assertSee(route('tenders.post-sale.show', $this->tender), false)
        ->assertDontSee(__('tenders.header.inform_result'));
});

it('shows "Informar resultado" only with Update in post-sale and View in Tenders', function () {
    $editor = m5Matrix(['tenders' => ['view'], 'post_sale' => ['view', 'update']]);
    $this->actingAs($editor)->get(route('tenders.show', $this->tender))->assertOk()->assertSee(route('tenders.results.edit', $this->tender), false);

    // Editar em pós-venda sem Ver em Editais: nada funciona.
    $noTenders = m5Matrix(['post_sale' => ['view', 'update']]);
    $this->actingAs($noTenders)->get(route('tenders.results.edit', $this->tender))->assertForbidden();
});

it('lets the default Operator inform results and register notes, but not delete them; the Manager does everything', function () {
    $operator = memberFor($this->company, 'operator');
    $manager = memberFor($this->company, 'manager');

    $this->actingAs($operator)->get(route('tenders.results.edit', $this->tender))->assertOk();
    $this->actingAs($operator)->get(route('tenders.commitment-notes.create', $this->tender))->assertOk();
    $this->actingAs($operator)->delete(route('tenders.commitment-notes.destroy', [$this->tender, $this->note]))->assertForbidden();

    $this->actingAs($manager)->delete(route('tenders.commitment-notes.destroy', [$this->tender, $this->note]))->assertRedirect();
    expect(CommitmentNote::withoutGlobalScopes()->count())->toBe(0);
});

it('honors individual overrides in post-sale (deny Update, allow Delete)', function () {
    $operator = memberFor($this->company, 'operator');
    app(PermissionManager::class)->setOverride($operator, Module::PostSale, PermissionAction::Update, PermissionEffect::Deny);
    app(PermissionManager::class)->setOverride($operator, Module::PostSale, PermissionAction::Delete, PermissionEffect::Allow);

    $this->actingAs($operator)->get(route('tenders.results.edit', $this->tender))->assertForbidden();
    $this->actingAs($operator)->put(route('tenders.results.update', $this->tender), ['items' => []])->assertForbidden();
    $this->actingAs($operator)->delete(route('tenders.commitment-notes.destroy', [$this->tender, $this->note]))->assertRedirect();
});

it('hides product names in the post-sale screens without View in Products', function () {
    $user = m5Matrix(['tenders' => ['view'], 'post_sale' => ['view', 'update', 'create']]);
    $name = Product::withoutGlobalScopes()->find($this->w['won1']->product_id)->name;

    foreach (['tenders.results.show', 'tenders.results.edit', 'tenders.post-sale.show', 'tenders.commitment-notes.create'] as $route) {
        $this->actingAs($user)->get(route($route, $this->tender))->assertOk()->assertDontSee($name);
    }
});

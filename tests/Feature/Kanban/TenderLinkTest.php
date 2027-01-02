<?php

use App\Models\Company;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Supplier;
use App\Models\Tender;
use App\Services\Addons\ModuleActivation;
use App\Services\Kanban\CardService;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
    $this->actingAs($this->admin);
    $this->board = kanbanBoardFor($this->company, ['Um']);
    $this->todo = $this->board->columns()->first();
    $this->tender = Tender::factory()->create(['company_id' => $this->company->id, 'number' => '123/2026', 'object' => 'Notebooks']);
});

it('links a card to a tender and shows the card on the tender page and the tender on the card', function () {
    $card = app(CardService::class)->create($this->board, $this->todo, ['title' => 'Preparar proposta'], $this->admin);

    $this->put(route('kanban.cards.update', [$this->board, $card]), [
        'title' => 'Preparar proposta', 'priority' => 'none', 'column' => $this->todo->uuid, 'tender' => $this->tender->uuid,
    ])->assertSessionHasNoErrors();
    expect($card->refresh()->tender_id)->toBe($this->tender->id);

    $this->get(route('kanban.cards.show', [$this->board, $card]))->assertOk()->assertSee(route('tenders.show', $this->tender), false);
    $this->get(route('tenders.show', $this->tender))->assertOk()->assertSee('Preparar proposta')->assertSee(route('kanban.cards.show', [$this->board, $card]), false);
});

it('refuses a tender from another company', function () {
    auth()->logout();
    $other = Company::factory()->create();
    $this->actingAs(companyAdminFor($other));
    $foreign = Tender::factory()->create(['company_id' => $other->id]);
    $this->actingAs($this->admin);
    $card = app(CardService::class)->create($this->board, $this->todo, ['title' => 'Um'], $this->admin);

    $this->put(route('kanban.cards.update', [$this->board, $card]), [
        'title' => 'Um', 'priority' => 'none', 'column' => $this->todo->uuid, 'tender' => $foreign->uuid,
    ])->assertSessionHasErrors('tender');
    expect($card->refresh()->tender_id)->toBeNull();
});

it('hides cards from private boards the user cannot see on the tender page', function () {
    $private = kanbanBoardFor($this->company, ['Segredo'], ['is_private' => true]);
    $card = app(CardService::class)->create($private, $private->columns()->first(), ['title' => 'Segredo do quadro'], $this->admin);
    $card->update(['tender_id' => $this->tender->id]);

    $viewer = userWithPermissions($this->company, ['kanban' => ['view'], 'tenders' => ['view']]);

    $this->actingAs($viewer)->get(route('tenders.show', $this->tender))->assertOk()->assertDontSee('Segredo do quadro');
    $this->actingAs($this->admin)->get(route('tenders.show', $this->tender))->assertOk()->assertSee('Segredo do quadro');
});

it('hides the Kanban section on the tender page when the module is off', function () {
    $card = app(CardService::class)->create($this->board, $this->todo, ['title' => 'Tarefa ligada'], $this->admin);
    $card->update(['tender_id' => $this->tender->id]);

    app(ModuleActivation::class)->set($this->company, 'kanban', false, $this->admin);

    $this->get(route('tenders.show', $this->tender))->assertOk()->assertDontSee('Tarefa ligada');
});

it('links a card to a public body, a product and a supplier, and shows it on their pages', function () {
    $body = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Prefeitura Teste']);
    $product = Product::factory()->create(['company_id' => $this->company->id, 'name' => 'Notebook Teste']);
    $supplier = Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Fornecedor Teste']);
    $card = app(CardService::class)->create($this->board, $this->todo, ['title' => 'Vínculos'], $this->admin);

    $this->put(route('kanban.cards.update', [$this->board, $card]), [
        'title' => 'Vínculos', 'priority' => 'none', 'column' => $this->todo->uuid,
        'public_body' => $body->uuid, 'product' => $product->uuid, 'supplier' => $supplier->uuid,
    ])->assertSessionHasNoErrors();
    $card->refresh();
    expect([$card->public_body_id, $card->product_id, $card->supplier_id])->toBe([$body->id, $product->id, $supplier->id]);

    $this->get(route('public-bodies.edit', $body))->assertOk()->assertSee('Vínculos')->assertSee(route('kanban.cards.show', [$this->board, $card]), false);
    $this->get(route('products.edit', $product))->assertOk()->assertSee('Vínculos');
    $this->get(route('suppliers.show', $supplier))->assertOk()->assertSee('Vínculos');
});

it('refuses a supplier from another company on a card', function () {
    auth()->logout();
    $other = Company::factory()->create();
    $this->actingAs(companyAdminFor($other));
    $foreign = Supplier::factory()->create(['company_id' => $other->id]);
    $this->actingAs($this->admin);
    $card = app(CardService::class)->create($this->board, $this->todo, ['title' => 'Um'], $this->admin);

    $this->put(route('kanban.cards.update', [$this->board, $card]), [
        'title' => 'Um', 'priority' => 'none', 'column' => $this->todo->uuid, 'supplier' => $foreign->uuid,
    ])->assertSessionHasErrors('supplier');
    expect($card->refresh()->supplier_id)->toBeNull();
});

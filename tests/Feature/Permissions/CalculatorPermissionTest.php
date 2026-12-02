<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\PriceSimulation;
use App\Services\Permissions\PermissionManager;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| M4 — permissões por ação, "Margens e valores financeiros" (P1) e "Negar Ver" de outros módulos (plano 5.3 e 3.6).
*/

function m4Content($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

beforeEach(function () {
    config(['ehda.rate_limits.exports_per_minute' => 1000]);
    $this->company = Company::factory()->create();
    $this->w = quoteWorldFor($this->company, 'Alfa');
    $this->quote = answeredQuoteFor($this->w);
    $this->w['item']->forceFill(['reference_price' => '17.90'])->save();
    $this->sim = PriceSimulation::factory()->fromQuote($this->quote)->forTenderItem($this->w['item'])->withReference('17.90')->create(['title' => 'Sim Alfa', 'tax_pct' => '8.50']);
    $this->actions = function (string $name, $user): int {
        $s = $this->sim;

        $response = match ($name) {
            'index' => $this->actingAs($user)->get(route('price-simulations.index')),
            'preview' => $this->actingAs($user)->post(route('price-simulations.preview'), simulationPayload()),
            'saved' => $this->actingAs($user)->get(route('price-simulations.saved')),
            'show' => $this->actingAs($user)->get(route('price-simulations.show', $s)),
            'store' => $this->actingAs($user)->post(route('price-simulations.store'), simulationPayload()),
            'update' => $this->actingAs($user)->put(route('price-simulations.update', $s), simulationPayload()),
            'export' => $this->actingAs($user)->get(route('price-simulations.export')),
            'destroy' => $this->actingAs($user)->delete(route('price-simulations.destroy', $s)),
        };

        return $response->getStatusCode();
    };
    $this->all = ['index', 'preview', 'saved', 'show', 'store', 'update', 'export', 'destroy'];
});

it('denies every route without calculator permission and hides the menu item and the "Simular" links', function () {
    $user = userWithPermissions($this->company, ['quotes' => ['view'], 'tenders' => ['view'], 'products' => ['view']]);

    foreach ($this->all as $name) {
        expect(($this->actions)($name, $user))->toBe(403, $name);
    }

    expect($this->actingAs($user)->get('/dashboard')->getContent())->not->toContain('>Calculadora<');
    $this->actingAs($user)->get(route('quotes.index', ['period' => 'all']))->assertDontSee('Simular');
    $this->actingAs($user)->get(route('tenders.show', $this->w['tender']))->assertOk()->assertDontSee('Simular')->assertDontSee('simulação salva');
});

it('lets a view-only user use the tool, preview and read, but never save, export or delete', function () {
    $user = userWithPermissions($this->company, ['calculator' => ['view']]);

    foreach (['index', 'preview', 'saved', 'show'] as $name) {
        expect(($this->actions)($name, $user))->toBe(200, $name);
    }
    foreach (['store', 'update', 'export', 'destroy'] as $name) {
        expect(($this->actions)($name, $user))->toBe(403, $name);
    }

    $html = $this->actingAs($user)->get(route('price-simulations.show', $this->sim))->getContent();
    expect($html)->not->toContain('Salvar alterações')->and($html)->not->toContain('Salvar como nova')->and($html)->not->toContain('Excluir simulação');
    expect($this->actingAs($user)->get(route('price-simulations.saved'))->getContent())->not->toContain('Exportar CSV');
});

it('lets each action alone open only its own route', function (string $action, array $allowed) {
    $user = userWithPermissions($this->company, ['calculator' => [$action]]);

    foreach (['store', 'update', 'export', 'destroy'] as $name) {
        $status = ($this->actions)($name, $user);
        in_array($name, $allowed, true) ? expect($status)->not->toBe(403, $name) : expect($status)->toBe(403, $name);
    }
})->with([
    'create' => ['create', ['store']],
    'update' => ['update', ['update']],
    'export' => ['export', ['export']],
    'delete' => ['delete', ['destroy']],
]);

it('honours individual overrides', function () {
    $operator = memberFor($this->company, 'operator');
    app(PermissionManager::class)->setOverride($operator, Module::Calculator, PermissionAction::Update, PermissionEffect::Deny);
    expect(($this->actions)('update', $operator))->toBe(403);

    $other = memberFor($this->company, 'operator');
    app(PermissionManager::class)->setOverride($other, Module::Calculator, PermissionAction::Export, PermissionEffect::Allow);
    expect(($this->actions)('export', $other))->toBe(200);
});

it('lets the default operator (no Margens) simulate, save and correct, sees the verdict but no margin anywhere', function () {
    $operator = memberFor($this->company, 'operator');

    expect(($this->actions)('store', $operator))->toBe(302)->and(($this->actions)('update', $operator))->toBe(302)
        ->and(($this->actions)('export', $operator))->toBe(403)->and(($this->actions)('destroy', $operator))->toBe(403);

    $urls = [
        $this->actingAs($operator)->get(route('price-simulations.index', ['quote' => $this->quote->uuid])),
        $this->actingAs($operator)->get(route('price-simulations.show', $this->sim)),
        $this->actingAs($operator)->get(route('price-simulations.saved')),
        $this->actingAs($operator)->post(route('price-simulations.preview'), simulationPayload()),
        $this->actingAs($operator)->get(route('tenders.show', $this->w['tender'])),
    ];

    foreach ($urls as $response) {
        $html = m4Content($response);
        expect($html)->not->toContain('Margem líquida')->and($html)->not->toContain('Margem líq.')->and($html)->not->toContain('24,47%')->and($html)->not->toContain('R$ 4,38')
            ->and($html)->not->toContain('R$ 1.752,00')->and($html)->not->toContain('R$ 2,36')->and($html)->not->toContain('R$ 17,90 − R$ 12,00');

    }

    $preview = m4Content($this->actingAs($operator)->post(route('price-simulations.preview'), simulationPayload()));
    expect($preview)->toContain('data-show-margins="0"')->toContain('Compensa')->toContain('R$ 15,69')->toContain('R$ 6.276,00')->toContain('Disponível para quem vê Margens e valores financeiros')
        ->toContain('15,00%')->not->toContain('x-text="netMarginText"')->not->toContain('x-text="netTotalText"');
});

it('shows margins to the manager and in the cell of the list, with the CSV margin columns', function () {
    $manager = memberFor($this->company, 'manager');

    $preview = m4Content($this->actingAs($manager)->post(route('price-simulations.preview'), simulationPayload()));
    expect($preview)->toContain('data-show-margins="1"')->toContain('R$ 4,38')->toContain('24,47%')->toContain('R$ 1.752,00')->toContain('R$ 2,36 · 15,00%')->toContain('24,47% ≥ 15,00% → Compensa');
    expect(m4Content($this->actingAs($manager)->get(route('price-simulations.saved'))))->toContain('Margem líq.');

    $csv = m4Content($this->actingAs($manager)->get(route('price-simulations.export')));
    expect($csv)->toContain('"Margem líquida unitária"')->toContain('"Margem líquida (%)"');
    expect(AuditLog::query()->where('action', 'price_simulations.exported')->latest('id')->firstOrFail()->meta['with_margins'])->toBeTrue();
});

it('exports without margin columns when the user has financials.view but not financials.export', function () {
    $user = userWithPermissions($this->company, ['calculator' => ['view', 'export'], 'financials' => ['view']]);

    expect(m4Content($this->actingAs($user)->get(route('price-simulations.saved'))))->toContain('Margem líq.');

    $csv = m4Content($this->actingAs($user)->get(route('price-simulations.export')));
    expect($csv)->not->toContain('Margem líquida')->toContain('Veredito')->toContain('Compensa');
    expect(AuditLog::query()->where('action', 'price_simulations.exported')->latest('id')->firstOrFail()->meta['with_margins'])->toBeFalse();
});

it('hides data of other modules without their View, on screens and CSV, and ignores their inputs', function () {
    $user = userWithPermissions($this->company, ['calculator' => ['view', 'create', 'export']]);
    $secrets = [$this->quote->code(), 'Fornecedor Alfa', 'PE Alfa/2026', $this->w['tender']->uuid, $this->quote->uuid, $this->w['item']->uuid];

    $urls = [
        route('price-simulations.index', ['quote' => $this->quote->uuid, 'tender_item' => $this->w['item']->uuid]),
        route('price-simulations.show', $this->sim),
        route('price-simulations.saved', ['tender' => $this->w['tender']->uuid, 'q' => $this->quote->code()]),
        route('price-simulations.export', ['tender' => $this->w['tender']->uuid, 'q' => $this->quote->code()]),
    ];

    foreach ($urls as $url) {
        $response = $this->actingAs($user)->get($url);
        expect($response->getStatusCode())->toBe(200, $url);

        foreach ($secrets as $secret) {
            expect(m4Content($response))->not->toContain($secret, "{$secret} em {$url}");
        }
    }

    // O orçamento e o item enviados no corpo são ignorados: nada de origem é gravado.
    $this->actingAs($user)->post(route('price-simulations.store'), simulationPayload(['quote' => $this->quote->uuid, 'tender_item' => $this->w['item']->uuid]))->assertRedirect();
    $s = PriceSimulation::query()->latest('id')->firstOrFail();
    expect($s->quote_id)->toBeNull()->and($s->tender_item_id)->toBeNull();

    // A lista mostra a origem sem código e sem fornecedor, e o CSV sem as colunas.
    expect(m4Content($this->actingAs($user)->get(route('price-simulations.saved'))))->toContain('Orçamento')->not->toContain('ORC-');
    expect(m4Content($this->actingAs($user)->get(route('price-simulations.export'))))->not->toContain('Fornecedor')->not->toContain('Edital')->not->toContain('Origem;Orçamento')->not->toContain('ORC-');
});

it('shows the product name without link-level exposure when only Produtos view is missing, and offers "Simular" in quotes and tenders with calculator view', function () {
    $user = userWithPermissions($this->company, ['calculator' => ['view'], 'quotes' => ['view'], 'tenders' => ['view'], 'products' => ['view'], 'suppliers' => ['view']]);

    $this->actingAs($user)->get(route('quotes.index', ['period' => 'all']))->assertSee('Simular');
    $this->actingAs($user)->get(route('tenders.show', $this->w['tender']))->assertSee('Simular')->assertSee('1 simulação salva');
    $this->actingAs($user)->get(route('price-simulations.index', ['quote' => $this->quote->uuid]))->assertOk()->assertSee('value="11,20"', false)->assertSee($this->quote->code());
});

<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\Company;
use App\Models\Quote;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| M3 — permissões por ação, "Negar Ver" de outros módulos e botões (ADR-0012, plano 5.2 e 3.6).
*/

function m3Content($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

beforeEach(function () {
    Storage::fake('local');
    config(['ehda.rate_limits.exports_per_minute' => 1000]);
    $this->company = Company::factory()->create();
    $this->w = quoteWorldFor($this->company, 'Alfa');
    $this->answered = Quote::factory()->forSupplier($this->w['supplier'], $this->w['contact'])->forTenderItem($this->w['item'])->answered('11.20', 10, '320.00')->withAttachment()->create();
    $this->actions = function (string $name, $user): int {
        $q = $this->w['quote'];
        $a = answerPayload($this->company);
        $store = quotePayload($this->company, $this->w);

        $response = match ($name) {
            'index' => $this->actingAs($user)->get(route('quotes.index')),
            'compare' => $this->actingAs($user)->get(route('quotes.compare')),
            'show' => $this->actingAs($user)->get(route('quotes.show', $q)),
            'attachment' => $this->actingAs($user)->get(route('quotes.attachment', $this->answered)),
            'create' => $this->actingAs($user)->get(route('quotes.create')),
            'store' => $this->actingAs($user)->post(route('quotes.store'), $store),
            'answer' => $this->actingAs($user)->put(route('quotes.answer', $q), $a),
            'export' => $this->actingAs($user)->get(route('quotes.export')),
            'compare.export' => $this->actingAs($user)->get(route('quotes.compare.export')),
            'destroy' => $this->actingAs($user)->delete(route('quotes.destroy', $q)),
        };

        return $response->getStatusCode();
    };
});

it('denies every quotes route without any quotes permission, and hides the menu item', function () {
    $user = userWithPermissions($this->company, ['products' => ['view']]);

    foreach (['index', 'compare', 'show', 'attachment', 'create', 'store', 'answer', 'export', 'compare.export', 'destroy'] as $name) {
        expect(($this->actions)($name, $user))->toBe(403, $name);
    }

    expect($this->actingAs($user)->get('/dashboard')->getContent())->not->toContain('>Orçamentos<');
});

it('lets a view-only user read but never change, create, export or delete', function () {
    $user = userWithPermissions($this->company, ['quotes' => ['view']]);

    foreach (['index', 'compare', 'show', 'attachment'] as $name) {
        expect(($this->actions)($name, $user))->toBe(200, $name);
    }
    foreach (['create', 'store', 'answer', 'export', 'compare.export', 'destroy'] as $name) {
        expect(($this->actions)($name, $user))->toBe(403, $name);
    }

    $html = $this->actingAs($user)->get(route('quotes.show', $this->w['quote']))->getContent();
    expect($html)->not->toContain('Salvar devolutiva')->and($html)->not->toContain('>Excluir')->and($html)->toContain('disabled');
    $list = $this->actingAs($user)->get(route('quotes.index'))->getContent();
    expect($list)->not->toContain('Solicitar orçamento')->and($list)->not->toContain('>Exportar<')->and($list)->not->toContain('Registrar devolutiva');
});

it('lets each action alone open only its own route', function (string $action, array $allowed) {
    $user = userWithPermissions($this->company, ['quotes' => [$action], 'products' => ['view'], 'suppliers' => ['view']]);

    foreach (['create', 'store', 'answer', 'export', 'destroy'] as $name) {
        $status = ($this->actions)($name, $user);
        in_array($name, $allowed, true) ? expect($status)->not->toBe(403, $name) : expect($status)->toBe(403, $name);
    }
})->with([
    'create' => ['create', ['create', 'store']],
    'update' => ['update', ['answer']],
    'export' => ['export', ['export']],
    'delete' => ['delete', ['destroy']],
]);

it('follows the default profiles: operator requests and answers, but neither exports nor deletes', function () {
    $operator = memberFor($this->company, 'operator');

    expect(($this->actions)('create', $operator))->toBe(200)
        ->and(($this->actions)('answer', $operator))->toBe(302)
        ->and(($this->actions)('export', $operator))->toBe(403)
        ->and(($this->actions)('destroy', $operator))->toBe(403);

    $html = $this->actingAs($operator)->get(route('quotes.show', $this->answered))->getContent();
    expect($html)->not->toContain('>Excluir');
});

it('requires view on Products and on Suppliers to request quotes (P1)', function (array $matrix) {
    $user = userWithPermissions($this->company, $matrix);

    expect(($this->actions)('create', $user))->toBe(403)->and(($this->actions)('store', $user))->toBe(403);
    $this->actingAs($user)->get(route('quotes.create'))->assertForbidden();
    $this->actingAs($user)->get(route('quotes.index'))->assertDontSee('Solicitar orçamento');
})->with([
    'without products' => [['quotes' => ['view', 'create'], 'suppliers' => ['view']]],
    'without suppliers' => [['quotes' => ['view', 'create'], 'products' => ['view']]],
]);

it('honours individual overrides: deny on top of a profile and allow on top of a profile', function () {
    $operator = memberFor($this->company, 'operator');
    app(PermissionManager::class)->setOverride($operator, Module::Quotes, PermissionAction::Update, PermissionEffect::Deny);
    expect(($this->actions)('answer', $operator))->toBe(403);

    $other = memberFor($this->company, 'operator');
    app(PermissionManager::class)->setOverride($other, Module::Quotes, PermissionAction::Export, PermissionEffect::Allow);
    expect(($this->actions)('export', $other))->toBe(200);
});

it('hides data of other modules without their View, on screens and CSV, and ignores their filters', function () {
    $user = userWithPermissions($this->company, ['quotes' => ['view', 'export']]);
    $contact = $this->w['contact'];
    $secrets = [$contact->name, $contact->email, (string) $contact->mobile, (string) $contact->phone, $this->w['supplier']->formattedCnpj(), 'PE Alfa/2026', $this->w['tender']->uuid, 'Objeto Alfa'];

    $urls = [
        route('quotes.index', ['period' => 'all', 'tender' => $this->w['tender']->uuid]),
        route('quotes.show', $this->answered),
        route('quotes.compare', ['product' => $this->w['product']->uuid, 'tender_item' => $this->w['item']->uuid]),
        route('quotes.export', ['period' => 'all', 'tender' => $this->w['tender']->uuid]),
        route('quotes.compare.export', ['product' => $this->w['product']->uuid, 'tender_item' => $this->w['item']->uuid]),
    ];

    foreach ($urls as $url) {
        $response = $this->actingAs($user)->get($url);
        expect($response->getStatusCode())->toBe(200, $url);
        $body = m3Content($response);

        foreach ($secrets as $needle) {
            if ($needle !== '') {
                expect(str_contains($body, $needle))->toBeFalse("{$url} shows {$needle}");
            }
        }
        // O nome do fornecedor e do produto continuam: são a identidade do orçamento (P1).
        expect($body)->toContain('Fornecedor Alfa')->and($body)->not->toContain('Margem');
        if (! str_contains($url, 'compare/export')) {
            expect($body)->toContain('Produto Alfa');
        }
    }

    // O filtro de edital foi ignorado: a lista não encolheu e o CSV não tem as colunas.
    $csv = m3Content($this->actingAs($user)->get(route('quotes.export', ['period' => 'all', 'tender' => $this->w['tender']->uuid])));
    $header = explode("\n", ltrim($csv, "\xEF\xBB\xBF"))[0];
    expect($header)->not->toContain('Contato')->and($header)->not->toContain('Telefone')->and($header)->not->toContain('E-mail')
        ->and($header)->not->toContain('Edital')->and($header)->not->toContain('Item')->and($header)->toContain('Fornecedor');
    expect(substr_count($csv, 'ORC-'))->toBe(2);

    $html = $this->actingAs($user)->get(route('quotes.index', ['period' => 'all']))->getContent();
    expect($html)->not->toContain('id="tender"')->and($html)->not->toContain('Todos os editais');
    $show = $this->actingAs($user)->get(route('quotes.show', $this->w['quote']))->getContent();
    expect($show)->not->toContain('/suppliers/')->and($show)->not->toContain('/products/')->and($show)->not->toContain('mailto:');
});

it('shows contact, tender and links when the modules are visible, with the mailto only while awaiting', function () {
    $user = userWithPermissions($this->company, ['quotes' => ['view'], 'suppliers' => ['view'], 'tenders' => ['view'], 'products' => ['view']]);

    $awaiting = $this->actingAs($user)->get(route('quotes.show', $this->w['quote']))->assertOk();
    $awaiting->assertSee($this->w['contact']->name)->assertSee('PE Alfa/2026')->assertSee('mailto:', false);

    $answered = $this->actingAs($user)->get(route('quotes.show', $this->answered))->assertOk();
    $answered->assertDontSee('mailto:', false);

    $csv = m3Content($this->actingAs(userWithPermissions($this->company, ['quotes' => ['export'], 'suppliers' => ['view'], 'tenders' => ['view']]))->get(route('quotes.export', ['period' => 'all'])));
    expect($csv)->toContain('Contato')->and($csv)->toContain('Edital')->and($csv)->toContain($this->w['contact']->name);
});

it('offers "Simular" only with Calculator view and an existing price-simulations route', function () {
    $withCalc = userWithPermissions($this->company, ['quotes' => ['view'], 'calculator' => ['view']]);
    $without = userWithPermissions($this->company, ['quotes' => ['view']]);

    // Sem a rota do M4 nenhum usuário vê o atalho.
    $this->actingAs($withCalc)->get(route('quotes.index', ['period' => 'all']))->assertDontSee('Simular');

    Route::middleware(['web', 'auth'])->get('/_test/price-simulations', fn () => 'ok')->name('price-simulations.index');
    app('router')->getRoutes()->refreshNameLookups();

    $this->actingAs($withCalc)->get(route('quotes.index', ['period' => 'all']))->assertSee('Simular')->assertSee('quote='.$this->answered->uuid, false);
    $this->actingAs($withCalc)->get(route('quotes.show', $this->answered))->assertSee('Simular na calculadora');
    $this->actingAs($without)->get(route('quotes.index', ['period' => 'all']))->assertDontSee('Simular');
});

it('never shows margins in any screen or CSV of the module, with or without financial view', function () {
    foreach ([companyAdminFor($this->company), userWithPermissions($this->company, ['quotes' => ['view', 'export'], 'financials' => ['view']])] as $user) {
        foreach ([route('quotes.index', ['period' => 'all']), route('quotes.show', $this->answered), route('quotes.compare'), route('quotes.export', ['period' => 'all'])] as $url) {
            expect(str_contains(m3Content($this->actingAs($user)->get($url)), 'Margem'))->toBeFalse($url);
        }
    }
});

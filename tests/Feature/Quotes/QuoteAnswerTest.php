<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Quote;
use App\Models\Supplier;
use Illuminate\Support\Facades\Storage;

/*
| M3 — devolutiva (plano 5.4): status, datas, tempo de resposta, frete, correção e prévia.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->w = cadastrosFor($this->company, 'Alfa');
    $this->quote = Quote::factory()->forSupplier($this->w['supplier'], $this->w['contact'])->state([
        'product_id' => $this->w['product']->id, 'requested_at' => '2026-11-17', 'target_price' => '11.65', 'reference_quantity' => '400.000',
    ])->create();
    $this->admin = companyAdminFor($this->company);
    $this->travelTo('2026-11-24 12:00:00');
});

function answerBody(array $overrides = []): array
{
    return array_merge(['price' => '11,80', 'lead_time_days' => '7', 'freight' => '180,00', 'tax_pct' => '12', 'answered_at' => '2026-11-19'], $overrides);
}

it('answers the quote: status, dates, author and response time', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), answerBody(['valid_until' => '2026-12-19']))
        ->assertRedirect(route('quotes.show', $this->quote))->assertSessionHas('status', 'Devolutiva do ORC-0001 registrada.');

    $q = Quote::withoutGlobalScopes()->find($this->quote->id);
    expect($q->status->value)->toBe('answered')->and($q->price)->toBe('11.80')->and($q->lead_time_days)->toBe(7)->and($q->freight)->toBe('180.00')
        ->and($q->tax_pct)->toBe('12.00')->and($q->answered_at->toDateString())->toBe('2026-11-19')->and($q->valid_until->toDateString())->toBe('2026-12-19')
        ->and($q->response_days)->toBe(2)->and($q->answered_by)->toBe($this->admin->id)
        ->and(AuditLog::where('action', 'quotes.answered')->count())->toBe(1);
    expect(AuditLog::where('action', 'quotes.answered')->first()->meta['response_days'])->toBe(2);
});

it('counts zero days when the supplier answers on the same day', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), answerBody(['answered_at' => '2026-11-17']))->assertRedirect();

    expect(Quote::withoutGlobalScopes()->find($this->quote->id)->response_days)->toBe(0);
});

it('rejects invalid answers and keeps the quote awaiting', function (array $overrides, string $field) {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), answerBody($overrides))->assertSessionHasErrors($field);

    $q = Quote::withoutGlobalScopes()->find($this->quote->id);
    expect($q->status->value)->toBe('awaiting')->and($q->price)->toBeNull();
})->with([
    'answer before request' => [['answered_at' => '2026-11-16'], 'answered_at'],
    'answer in the future' => [['answered_at' => '2026-11-25'], 'answered_at'],
    'valid before answer' => [['valid_until' => '2026-11-18'], 'valid_until'],
    'price zero' => [['price' => '0'], 'price'],
    'price negative' => [['price' => '-1'], 'price'],
    'price missing' => [['price' => ''], 'price'],
    'price text' => [['price' => 'abc'], 'price'],
    'lead time missing' => [['lead_time_days' => ''], 'lead_time_days'],
    'lead time negative' => [['lead_time_days' => '-1'], 'lead_time_days'],
    'tax 100' => [['tax_pct' => '100'], 'tax_pct'],
    'freight negative' => [['freight' => '-5'], 'freight'],
]);

it('stores an empty freight as unknown and zero as included', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), answerBody(['freight' => '', 'tax_pct' => '']))->assertRedirect();
    $q = Quote::withoutGlobalScopes()->find($this->quote->id);
    expect($q->freight)->toBeNull()->and($q->tax_pct)->toBeNull();
    $this->actingAs($this->admin)->get(route('quotes.index', ['period' => 'all']))->assertSee('Não informado');
    $this->actingAs($this->admin)->get(route('quotes.show', $this->quote))->assertSee('Frete total não informado');

    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), answerBody(['freight' => '0']))->assertRedirect();
    expect(Quote::withoutGlobalScopes()->find($this->quote->id)->freight)->toBe('0.00');
    $this->actingAs($this->admin)->get(route('quotes.index', ['period' => 'all']))->assertSee('Incluso (CIF)');
});

it('treats a second answer as a correction: stays answered, audits an update and recalculates the response time', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), answerBody())->assertRedirect();
    $other = memberFor($this->company, 'manager');

    $this->actingAs($other)->put(route('quotes.answer', $this->quote), answerBody(['price' => '11,90', 'answered_at' => '2026-11-21']))
        ->assertSessionHas('status', 'Devolutiva do ORC-0001 atualizada.');

    $q = Quote::withoutGlobalScopes()->find($this->quote->id);
    expect($q->status->value)->toBe('answered')->and($q->price)->toBe('11.90')->and($q->response_days)->toBe(4)
        ->and($q->answered_by)->toBe($this->admin->id) // quem respondeu primeiro continua
        ->and(AuditLog::where('action', 'quotes.answered')->count())->toBe(1)
        ->and(AuditLog::where('action', 'quotes.updated')->get()->contains(fn ($log) => isset($log->meta['changes']['price'])))->toBeTrue();
});

it('shows the server-side preview: price versus target, best other price and total cost', function () {
    $this->actingAs($this->admin)->put(route('quotes.answer', $this->quote), answerBody())->assertRedirect();
    Quote::factory()->forSupplier(Supplier::factory()->create(['company_id' => $this->company->id, 'name' => 'Limpamais']))->state(['product_id' => $this->w['product']->id])->answered('11.20', 10, '320.00')->create();

    $this->actingAs($this->admin)->get(route('quotes.show', $this->quote))->assertOk()
        ->assertSee('+1,3% (+R$ 0,15)')->assertSee('R$ 11,20 · Limpamais')->assertSee('R$ 4.900,00')->assertSee('Custo total (400 Galão + frete total)')
        ->assertSee('Ver comparativo')->assertSee('Simular na calculadora');
});

it('blocks answering with the update permission denied and keeps the form read-only', function () {
    $viewer = userWithPermissions($this->company, ['quotes' => ['view']]);
    $this->actingAs($viewer)->put(route('quotes.answer', $this->quote), answerBody())->assertForbidden();
    $this->actingAs($viewer)->get(route('quotes.show', $this->quote))->assertOk()->assertSee('Você pode ver este registro, mas não tem permissão para editar.');
});

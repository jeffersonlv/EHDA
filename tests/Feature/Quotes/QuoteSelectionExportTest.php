<?php

use App\Models\Company;
use App\Models\Quote;
use Symfony\Component\HttpFoundation\StreamedResponse;

/*
| Exportar só os selecionados na lista de orçamentos: a seleção é filtrada pela empresa (ADR-0003).
*/

function selectionBody($response): string
{
    return $response->baseResponse instanceof StreamedResponse ? (string) $response->streamedContent() : (string) $response->getContent();
}

beforeEach(function () {
    $this->companyA = Company::factory()->create();
    $this->companyB = Company::factory()->create();
    $this->worldA = quoteWorldFor($this->companyA, 'Alfa');
    $this->worldB = quoteWorldFor($this->companyB, 'Beta');
    $this->adminA = companyAdminFor($this->companyA);
});

it('exports only the selected quotes of the own company', function () {
    $mine = Quote::withoutGlobalScopes()->where('company_id', $this->companyA->id)->first();
    $theirs = Quote::withoutGlobalScopes()->where('company_id', $this->companyB->id)->first();

    $response = $this->actingAs($this->adminA)->get(route('quotes.export', ['ids' => [$mine->uuid, $theirs->uuid]]))->assertOk();
    $body = selectionBody($response);

    // Um cabeçalho e uma linha: a de outra empresa nunca entra, mesmo com UUID válido.
    $rows = array_values(array_filter(explode("\n", trim($body))));
    expect($rows)->toHaveCount(2)
        ->and($rows[1])->toContain($mine->code());
});

it('rejects a selection that is not a list of uuids', function () {
    $this->actingAs($this->adminA)->get(route('quotes.export', ['ids' => ['nao-e-uuid']]))->assertSessionHasErrors('ids.0');
});

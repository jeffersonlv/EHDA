<?php

use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;

/*
| Sanfona e badges clicáveis do pós-venda: a marcação que a tela precisa para rolar até o bloco e abri-lo.
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->w = postSaleWorldFor($this->company);
    $this->tender = $this->w['tender'];
    $this->admin = companyAdminFor($this->company);
    $this->note = CommitmentNote::factory()->forTender($this->tender)->create(['number' => '2026NE000873']);
    CommitmentNoteItem::factory()->forNote($this->note)->create(['tender_item_id' => $this->w['won1']->id, 'quantity' => '600.000', 'unit_price' => '46.00']);
});

it('liga cada etapa da barra ao bloco correspondente', function () {
    $html = $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk()->getContent();

    foreach (['commitments', 'purchases', 'invoices', 'margins'] as $anchor) {
        expect($html)
            ->toContain('href="#'.$anchor.'"')
            ->toContain('id="'.$anchor.'"')
            ->toContain("x-data=\"collapsible('{$anchor}')\"");
    }
});

it('torna recolhível cada bloco, inclusive o de cada nota de empenho', function () {
    $html = $this->actingAs($this->admin)->get(route('tenders.post-sale.show', $this->tender))->assertOk()->getContent();

    expect($html)
        ->toContain("x-data=\"collapsible('note-{$this->note->uuid}')\"")
        ->toContain('data-collapsible')
        ->toContain('aria-label="Mostrar ou ocultar seção"');
});

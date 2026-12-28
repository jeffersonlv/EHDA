<?php

use App\Enums\TenderStatus;
use App\Models\Company;
use App\Models\PublicBody;
use App\Models\Tender;

/*
| Quadro (kanban) da lista de editais: mesma lista e filtros, agrupada por situação.
*/

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->company->updateSettings(['timezone' => 'America/Sao_Paulo']);
    $this->publicBody = PublicBody::factory()->create(['company_id' => $this->company->id, 'name' => 'Prefeitura de Nova Aurora']);
    $this->admin = companyAdminFor($this->company);
});

it('shows the board with one column per situation, using the same filters as the list', function () {
    Tender::factory()->forPublicBody($this->publicBody)->pendingSession(200)->create(['number' => 'PE 106/2026']);
    Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 103/2026', 'session_at' => now()->addDays(5), 'status' => TenderStatus::Scheduled]);
    Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 900/2026', 'status' => TenderStatus::PartiallyWon]);
    Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 800/2026', 'status' => TenderStatus::Lost]);

    $response = $this->actingAs($this->admin)->get(route('tenders.index', ['view' => 'board']))->assertOk()
        ->assertSee('aria-current="page"', false)
        ->assertSee('id="board-scheduled"', false)
        ->assertSee('id="board-pending"', false)
        ->assertSee('id="board-won"', false)
        ->assertSee('id="board-lost"', false)
        ->assertSee('editais neste filtro', false)
        ->assertSee('PE 106/2026')->assertSee('PE 103/2026')->assertSee('PE 900/2026')->assertSee('PE 800/2026')
        ->assertSee('Prefeitura de Nova Aurora')
        ->assertSee('0 de 0 itens informados', false)
        ->assertDontSee('<table', false);

    $html = $response->getContent();
    expect($html)->toMatch('/id="board-pending".*?pill-count tabular-nums">1<\/span>/s')
        ->and($html)->toMatch('/id="board-won".*?pill-count tabular-nums">1<\/span>/s');

    $this->actingAs($this->admin)->get(route('tenders.index'))->assertOk()->assertSee('<table', false);
});

it('keeps the list filters on the board, such as the search and the result tab', function () {
    Tender::factory()->forPublicBody($this->publicBody)->pendingSession(200)->create(['number' => 'PE 001/2026']);
    Tender::factory()->forPublicBody($this->publicBody)->pendingSession(300)->create(['number' => 'PE 002/2026']);
    Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 003/2026', 'session_at' => now()->addDays(3), 'status' => TenderStatus::Scheduled]);

    $this->actingAs($this->admin)->get(route('tenders.index', ['view' => 'board', 'q' => 'PE 001']))
        ->assertSee('PE 001/2026')->assertDontSee('PE 002/2026')->assertDontSee('PE 003/2026');

    $this->actingAs($this->admin)->get(route('tenders.index', ['view' => 'board', 'tab' => 'scheduled']))
        ->assertSee('PE 003/2026')->assertDontSee('PE 001/2026');
});

it('limits each column to 20 cards and links to the full list when there are more', function () {
    for ($i = 1; $i <= 21; $i++) {
        Tender::factory()->forPublicBody($this->publicBody)->pendingSession(200 + $i)->create(['number' => sprintf('PE %03d/2026', $i)]);
    }

    $this->actingAs($this->admin)->get(route('tenders.index', ['view' => 'board']))
        ->assertSee('Ver todos os 21 na lista')
        ->assertSee('PE 021/2026')          // pendente mais antigo primeiro (fila)
        ->assertDontSee('PE 001/2026');     // o 21º da fila fica de fora
});

it('shows the empty state on the board when the filter matches nothing', function () {
    Tender::factory()->forPublicBody($this->publicBody)->create(['number' => 'PE 001/2026']);

    $this->actingAs($this->admin)->get(route('tenders.index', ['view' => 'board', 'q' => 'inexistente']))
        ->assertOk()->assertSee('Nenhum edital encontrado com estes filtros.', false)->assertDontSee('id="board-pending"', false);
});

it('rejects an unknown view mode', function () {
    $this->actingAs($this->admin)->get(route('tenders.index', ['view' => 'x']))->assertSessionHasErrors('view');
});

it('never shows another company\'s editais on the board', function () {
    $other = Company::factory()->create();
    $otherBody = PublicBody::factory()->create(['company_id' => $other->id, 'name' => 'Órgão da empresa B']);
    Tender::factory()->forPublicBody($otherBody)->pendingSession(200)->create(['company_id' => $other->id, 'number' => 'PE 777/2026']);
    Tender::factory()->forPublicBody($this->publicBody)->pendingSession(200)->create(['number' => 'PE 111/2026']);

    $this->actingAs($this->admin)->get(route('tenders.index', ['view' => 'board']))
        ->assertSee('PE 111/2026')
        ->assertDontSee('PE 777/2026')
        ->assertDontSee('Órgão da empresa B');
});

it('opens the view chosen last in this browser, and the list when nothing was chosen', function () {
    Tender::factory()->forPublicBody($this->publicBody)->pendingSession(200)->create(['number' => 'PE 050/2026']);

    $this->actingAs($this->admin)->get(route('tenders.index'))->assertOk()->assertSee('<table', false);

    $this->actingAs($this->admin)->withCookie(Tender::VIEW_COOKIE, 'board')->get(route('tenders.index'))
        ->assertOk()->assertSee('id="board-pending"', false)->assertDontSee('<table', false);

    $this->actingAs($this->admin)->withCookie(Tender::VIEW_COOKIE, 'board')->get(route('tenders.index', ['view' => 'list']))
        ->assertOk()->assertSee('<table', false)
        ->assertCookie(Tender::VIEW_COOKIE, 'list');
});

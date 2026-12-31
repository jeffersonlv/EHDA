<?php

use App\Models\Company;
use App\Models\PublicBody;
use App\Models\Supplier;
use App\Models\Tender;

/*
| Busca global (topbar): só mostra o que é da empresa do usuário (ADR-0003).
*/

beforeEach(function () {
    $this->companyA = Company::factory()->create();
    $this->companyB = Company::factory()->create();

    $bodyA = PublicBody::factory()->create(['company_id' => $this->companyA->id, 'name' => 'Prefeitura Alfa']);
    $bodyB = PublicBody::factory()->create(['company_id' => $this->companyB->id, 'name' => 'Prefeitura Beta']);

    Tender::factory()->forPublicBody($bodyA)->create(['number' => 'PE 777/2026', 'object' => 'Caneta azul para escritório']);
    Tender::factory()->forPublicBody($bodyB)->create(['number' => 'PE 888/2026', 'object' => 'Caneta vermelha para escola']);

    Supplier::factory()->create(['company_id' => $this->companyA->id, 'name' => 'Papelaria Alfa']);
    Supplier::factory()->create(['company_id' => $this->companyB->id, 'name' => 'Papelaria Beta']);

    $this->adminA = companyAdminFor($this->companyA);
});

it('finds only the own company records, grouped by module', function () {
    $html = $this->actingAs($this->adminA)->get(route('search.index', ['q' => 'Caneta']))->assertOk()->getContent();

    expect($html)->toContain('PE 777/2026')
        ->and($html)->not->toContain('PE 888/2026')
        ->and($html)->not->toContain('Caneta vermelha');
});

it('does not reveal another company through supplier or public body names', function () {
    $papel = $this->actingAs($this->adminA)->get(route('search.index', ['q' => 'Papelaria']))->assertOk()->getContent();
    expect($papel)->toContain('Papelaria Alfa')->and($papel)->not->toContain('Papelaria Beta');

    $orgaos = $this->actingAs($this->adminA)->get(route('search.index', ['q' => 'Prefeitura']))->assertOk()->getContent();
    expect($orgaos)->toContain('Prefeitura Alfa')->and($orgaos)->not->toContain('Prefeitura Beta');

    $numero = $this->actingAs($this->adminA)->get(route('search.index', ['q' => 'PE 888']))->assertOk()->getContent();
    expect($numero)->not->toContain('PE 888/2026');
});

it('asks for at least two characters and shows an empty state without results', function () {
    $short = $this->actingAs($this->adminA)->get(route('search.index', ['q' => 'a']))->assertOk()->getContent();
    expect($short)->toContain('Digite pelo menos 2 letras');

    $none = $this->actingAs($this->adminA)->get(route('search.index', ['q' => 'zzzzqqq']))->assertOk()->getContent();
    expect($none)->toContain('Nenhum resultado');
});

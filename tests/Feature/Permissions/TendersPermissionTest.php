<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\Company;
use App\Models\Document;
use App\Models\Tender;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\Storage;

/*
| M2 — permissões do módulo Editais (ADR-0012, plano 5.5). Sem a ação → 403; com ela → passa.
*/

/**
 * Rota => [matriz exigida, método].
 *
 * @return array<string, array{0: array<string, list<string>>, 1: string}>
 */
function m2RouteActions(): array
{
    return [
        'tenders.index' => [['tenders' => ['view']], 'GET'],
        'tenders.export' => [['tenders' => ['export']], 'GET'],
        'tenders.create' => [['tenders' => ['create']], 'GET'],
        'tenders.store' => [['tenders' => ['create']], 'POST'],
        'tenders.show' => [['tenders' => ['view']], 'GET'],
        'tenders.edit' => [['tenders' => ['update']], 'GET'],
        'tenders.update' => [['tenders' => ['update']], 'PUT'],
        'tenders.destroy' => [['tenders' => ['delete']], 'DELETE'],
        'tenders.clarifications' => [['tenders' => ['view']], 'GET'],
        'tenders.documents.index' => [['tenders' => ['view']], 'GET'],
        'tenders.documents.store' => [['tenders' => ['update']], 'POST'],
        'tenders.documents.attach' => [['tenders' => ['update'], 'documents' => ['view']], 'POST'],
        'tenders.documents.detach' => [['tenders' => ['update'], 'documents' => ['view']], 'DELETE'],
        'tenders.documents.destroy' => [['tenders' => ['update']], 'DELETE'],
        'tenders.documents.download' => [['tenders' => ['view']], 'GET'],
    ];
}

beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->tender = tenderFor($this->company, 2);
    $this->general = Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Certidão Geral']);
    $this->other = Document::factory()->create(['company_id' => $this->company->id, 'name' => 'Outro geral']);
    $this->specific = Document::factory()->create(['company_id' => $this->company->id, 'tender_id' => $this->tender->id, 'name' => 'Edital PDF']);
    $this->tender->generalDocuments()->attach($this->general->id, ['company_id' => $this->company->id]);
});

function m2PermissionUrl(string $name, Tender $tender, Document $general, Document $specific): string
{
    return match (true) {
        in_array($name, ['tenders.index', 'tenders.export', 'tenders.create', 'tenders.store'], true) => route($name),
        $name === 'tenders.documents.detach' => route($name, [$tender, $general]),
        in_array($name, ['tenders.documents.destroy', 'tenders.documents.download'], true) => route($name, [$tender, $specific]),
        default => route($name, $tender),
    };
}

it('answers 403 on every tenders route without permissions and hides the menu item', function (string $name) {
    [, $method] = m2RouteActions()[$name];
    $user = userWithPermissions($this->company, []);

    $this->actingAs($user)->call($method, m2PermissionUrl($name, $this->tender, $this->general, $this->specific))->assertForbidden();
    expect($this->actingAs($user)->get('/dashboard')->getContent())->not->toContain('>Editais<');
})->with(fn () => array_keys(m2RouteActions()));

it('passes the authorization of each route with only its action granted', function (string $name) {
    [$matrix, $method] = m2RouteActions()[$name];
    $user = userWithPermissions($this->company, $matrix);

    $response = $this->actingAs($user)->call($method, m2PermissionUrl($name, $this->tender, $this->general, $this->specific), [
        'document_uuids' => [$this->other->uuid],
    ]);

    expect($response->getStatusCode())->not->toBe(403)->not->toBe(404)->not->toBe(500);
})->with(fn () => array_keys(m2RouteActions()));

it('answers 403 with only View on write and export routes', function (string $name) {
    [$matrix, $method] = m2RouteActions()[$name];
    $user = userWithPermissions($this->company, ['tenders' => ['view'], 'documents' => ['view']]);

    $response = $this->actingAs($user)->call($method, m2PermissionUrl($name, $this->tender, $this->general, $this->specific));

    ($matrix['tenders'] ?? []) === ['view'] ? expect($response->getStatusCode())->toBe(200) : $response->assertForbidden();
})->with(fn () => array_keys(m2RouteActions()));

it('applies individual deny and allow overrides', function () {
    $manager = app(PermissionManager::class);

    $denied = memberFor($this->company, 'manager');
    $manager->setOverride($denied, Module::Tenders, PermissionAction::Update, PermissionEffect::Deny);
    $this->actingAs($denied)->get(route('tenders.edit', $this->tender))->assertForbidden();

    $allowed = memberFor($this->company, 'operator');
    $manager->setOverride($allowed, Module::Tenders, PermissionAction::Export, PermissionEffect::Allow);
    $this->actingAs($allowed)->get(route('tenders.export'))->assertOk();
});

it('lets the default Operator create and edit, but not delete or export (buttons hidden)', function () {
    $operator = memberFor($this->company, 'operator');

    $this->actingAs($operator)->get(route('tenders.create'))->assertOk();
    $this->actingAs($operator)->get(route('tenders.edit', $this->tender))->assertOk();
    $this->actingAs($operator)->delete(route('tenders.destroy', $this->tender))->assertForbidden();
    $this->actingAs($operator)->get(route('tenders.export'))->assertForbidden();

    $index = $this->actingAs($operator)->get(route('tenders.index'))->getContent();
    $show = $this->actingAs($operator)->get(route('tenders.show', $this->tender))->getContent();
    expect($index)->toContain(route('tenders.create'))->not->toContain(route('tenders.export'))
        ->and($show)->toContain(route('tenders.edit', $this->tender))->not->toContain('value="DELETE"');
});

it('needs documents.view to see, attach, detach and download general documents from the tab (M1 rule SEC1-01)', function () {
    $user = userWithPermissions($this->company, ['tenders' => ['view', 'update']]);

    $this->actingAs($user)->post(route('tenders.documents.attach', $this->tender), ['document_uuids' => [$this->other->uuid]])->assertForbidden();
    $this->actingAs($user)->delete(route('tenders.documents.detach', [$this->tender, $this->general]))->assertForbidden();
    expect($this->tender->generalDocuments()->count())->toBe(1);
    $html = $this->actingAs($user)->get(route('tenders.documents.index', $this->tender))->assertOk()->getContent();

    expect($html)->not->toContain('Certidão Geral')
        ->and($html)->toContain('1 documento geral vinculado')
        ->and($html)->not->toContain(route('documents.download', $this->general))
        ->and($html)->not->toContain(route('tenders.documents.detach', [$this->tender, $this->general]))
        ->and($html)->not->toContain('Anexar documentos gerais')
        ->and($html)->toContain(route('tenders.documents.download', [$this->tender, $this->specific]));
    $this->actingAs($user)->get(route('documents.download', $this->general))->assertForbidden();
});

it('hides New, Edit, Delete, Export, Attach, Upload and Detach without the actions', function () {
    $viewer = userWithPermissions($this->company, ['tenders' => ['view'], 'documents' => ['view']]);

    $index = $this->actingAs($viewer)->get(route('tenders.index'))->getContent();
    $docs = $this->actingAs($viewer)->get(route('tenders.documents.index', $this->tender))->getContent();
    $clar = $this->actingAs($viewer)->get(route('tenders.clarifications', $this->tender))->getContent();

    expect($index)->not->toContain(route('tenders.create'))->not->toContain(route('tenders.export'))
        ->and($docs)->not->toContain(route('tenders.edit', $this->tender))
        ->and($docs)->not->toContain('value="DELETE"')
        ->and($docs)->not->toContain('Anexar documentos gerais')
        ->and($docs)->not->toContain('Enviar arquivo')
        ->and($docs)->not->toContain('Substituir')
        ->and($docs)->toContain(route('documents.download', $this->general))
        ->and($clar)->not->toContain('Registrar esclarecimento');
});

it('hides the Specific tab in Documentações without tenders.view', function () {
    $both = userWithPermissions($this->company, ['tenders' => ['view'], 'documents' => ['view']]);
    $onlyDocs = userWithPermissions($this->company, ['documents' => ['view']]);

    expect($this->actingAs($both)->get(route('documents.index'))->getContent())->toContain('Específicas de editais')
        ->and($this->actingAs($onlyDocs)->get(route('documents.index'))->getContent())->not->toContain('Específicas de editais');
    $this->actingAs($onlyDocs)->get(route('documents.index', ['tab' => 'specific']))->assertForbidden();
});

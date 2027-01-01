<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;

/*
| Aba "Logs" em Configurações (OWASP A09): trilha da empresa, filtros e isolamento entre empresas.
*/

it('shows only the company own audit trail to its admin', function () {
    $adminA = companyAdminFor();
    $adminB = companyAdminFor();

    AuditLog::record('tenders.exported', $adminA->company, [], $adminA);
    AuditLog::record('storage.quota_requested', $adminB->company, [], $adminB);

    $this->actingAs($adminA)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('Exportou editais')
        ->assertDontSee('Pediu mais armazenamento');
});

it('ignores company_id sent by the request', function () {
    $adminA = companyAdminFor();
    $adminB = companyAdminFor();

    AuditLog::record('storage.quota_requested', $adminB->company, [], $adminB);

    $this->actingAs($adminA)->get(route('settings.logs.index', ['company_id' => $adminB->company_id]))
        ->assertOk()
        ->assertDontSee('Pediu mais armazenamento');
});

it('is closed to members who are not company admins', function () {
    $member = memberFor();

    $this->actingAs($member)->get(route('settings.logs.index'))->assertForbidden();
});

it('redirects guests to login', function () {
    $this->get(route('settings.logs.index'))->assertRedirect(route('login'));
});

it('filters by user, action and period in the company time zone', function () {
    $admin = companyAdminFor();
    $other = memberFor($admin->company, attributes: ['name' => 'Beatriz Outra']);

    AuditLog::record('quotes.exported', $admin->company, [], $admin);
    AuditLog::record('tenders.exported', $admin->company, [], $other);

    // Checa as células da tabela (</td>): o dropdown de ações lista os rótulos de todas as ações da empresa.
    $this->actingAs($admin)->get(route('settings.logs.index', ['user' => $other->uuid]))
        ->assertOk()
        ->assertSee('Exportou editais</td>', false)
        ->assertDontSee('Exportou orçamentos</td>', false);

    $this->actingAs($admin)->get(route('settings.logs.index', ['action' => 'quotes.exported']))
        ->assertOk()
        ->assertSee('Exportou orçamentos</td>', false)
        ->assertDontSee('Exportou editais</td>', false);

    $old = AuditLog::record('users.created', $admin->company, [], $admin);
    $old->forceFill(['created_at' => now()->subDays(40)])->saveQuietly();

    $this->actingAs($admin)->get(route('settings.logs.index', ['from' => now()->subDays(7)->format('Y-m-d')]))
        ->assertOk()
        ->assertDontSee('Usuário · Criado</td>', false)
        ->assertSee('Exportou orçamentos</td>', false);

    $this->actingAs($admin)->get(route('settings.logs.index', ['to' => now()->subDays(30)->format('Y-m-d')]))
        ->assertOk()
        ->assertSee('Usuário · Criado</td>', false)
        ->assertDontSee('Exportou orçamentos</td>', false);
});

it('rejects filters pointing at users or actions outside the company', function () {
    $adminA = companyAdminFor();
    $adminB = companyAdminFor();
    AuditLog::record('storage.quota_requested', $adminB->company, [], $adminB);

    $this->actingAs($adminA)->get(route('settings.logs.index', ['user' => $adminB->uuid]))->assertSessionHasErrors('user');
    $this->actingAs($adminA)->get(route('settings.logs.index', ['action' => 'storage.quota_requested']))->assertSessionHasErrors('action');
    $this->actingAs($adminA)->get(route('settings.logs.index', ['from' => 'ontem']))->assertSessionHasErrors('from');
});

it('shows platform maintenance without naming the platform admin', function () {
    $adminA = companyAdminFor();
    $platform = platformAdmin(['name' => 'Equipe Interna']);

    AuditLog::create([
        'user_id' => $platform->getKey(),
        'company_id' => $adminA->company_id,
        'action' => 'platform.company_suspended',
        'subject_type' => Company::class,
        'subject_id' => $adminA->company_id,
        'meta' => ['via' => 'platform'],
    ]);

    $this->actingAs($adminA)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('Suporte da plataforma')
        ->assertSee('Empresa suspensa pela plataforma')
        ->assertDontSee('Equipe Interna');
});

it('marks actions taken during support access', function () {
    $adminA = companyAdminFor(attributes: ['name' => 'Carlos Admin']);
    $target = memberFor($adminA->company, attributes: ['name' => 'Dora Usuária']);

    AuditLog::create([
        'user_id' => $target->getKey(),
        'company_id' => $adminA->company_id,
        'action' => 'quotes.exported',
        'meta' => ['impersonated_by' => 4815162342],
    ]);

    // Id sentinela improvável no HTML: '999' colidia com dígitos de assets/URLs e quebrava o teste sem vazamento.
    $this->actingAs($adminA)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('Dora Usuária (acesso de suporte)')
        ->assertDontSee('4815162342');
});

it('lists the changed field names of an update without the values', function () {
    $admin = companyAdminFor();

    AuditLog::record('tenders.updated', $admin->company, ['changes' => ['status' => ['open', 'closed']]], $admin);

    $this->actingAs($admin)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('<span class="text-sm text-ink-muted">Campos alterados: status</span>', false);
});

it('adds the Logs tab next to Conectar minha IA', function () {
    $admin = companyAdminFor();

    $this->actingAs($admin)->get(route('settings.mcp.index'))
        ->assertOk()
        ->assertSee('href="'.route('settings.logs.index').'"', false)
        ->assertSee('>Logs<', false);
});

it('names the record in the action, such as the document downloaded', function () {
    $admin = companyAdminFor();
    $document = Document::factory()->create(['company_id' => $admin->company_id, 'name' => 'Certidão Negativa Federal.pdf']);

    AuditLog::record('documents.downloaded', $document, [], $admin);

    $this->actingAs($admin)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('Baixou documento: Certidão Negativa Federal.pdf</td>', false);
});

it('keeps the name of a deleted record in the history', function () {
    $admin = companyAdminFor();
    $document = Document::factory()->create(['company_id' => $admin->company_id, 'name' => 'Contrato Antigo.pdf']);

    AuditLog::record('documents.deleted', $document, ['name' => 'Contrato Antigo.pdf'], $admin);
    $document->delete();

    $this->actingAs($admin)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('Documento · Excluído: Contrato Antigo.pdf</td>', false);
});

it('never names a record that belongs to another company', function () {
    $adminA = companyAdminFor();
    $adminB = companyAdminFor();
    $documentB = Document::factory()->create(['company_id' => $adminB->company_id, 'name' => 'Segredo da Empresa B.pdf']);

    AuditLog::create([
        'user_id' => $adminA->getKey(),
        'company_id' => $adminA->company_id,
        'action' => 'documents.downloaded',
        'subject_type' => Document::class,
        'subject_id' => $documentB->getKey(),
    ]);

    $this->actingAs($adminA)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('Baixou documento</td>', false)
        ->assertDontSee('Segredo da Empresa B.pdf');
});

it('shows the counts, status change and field names that the actions record', function () {
    $admin = companyAdminFor();

    AuditLog::record('tenders.exported', null, ['rows' => 3], $admin);
    AuditLog::record('tenders.status_changed', $admin->company, ['from' => 'pending', 'to' => 'won'], $admin);
    AuditLog::record('users.updated', $admin->company, ['before' => ['name' => 'Ana'], 'after' => ['name' => 'Ana Lima']], $admin);
    AuditLog::record('products.suppliers_synced', $admin->company, ['attached' => ['a', 'b'], 'detached' => ['c']], $admin);

    $this->actingAs($admin)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('3 registros</span>', false)
        ->assertSee('De Pendente para Venceu todos os itens', false)
        ->assertSee('Campos alterados: name', false)
        ->assertSee('Vinculados: 2 · Desvinculados: 1', false);
});

it('details exports with the filters used and the MCP tool call', function () {
    $admin = companyAdminFor();

    AuditLog::record('tenders.exported', null, ['filters' => ['q' => 'escola', 'status' => 'pending', 'page' => null], 'rows' => 2], $admin);
    AuditLog::record('mcp.call', null, ['via' => 'mcp', 'tool' => 'list_tenders', 'stage' => 'preview', 'rows' => 4], $admin);

    $this->actingAs($admin)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('Filtros: Busca, Situação', false)
        ->assertSee('2 registros', false)
        ->assertSee('Ferramenta: list_tenders', false)
        ->assertSee('Etapa: prévia', false)
        ->assertSee('4 registros', false);
});

it('names the documents attached to a tender and the failed login reason', function () {
    $admin = companyAdminFor();
    $tender = $admin->company;

    AuditLog::record('tenders.documents_attached', $tender, ['documents' => ['uuid-1'], 'names' => ['Certidão FGTS.pdf']], $admin);
    AuditLog::create([
        'company_id' => $admin->company_id,
        'action' => 'auth.login_failed',
        'meta' => ['email_hash' => 'x', 'reason' => 'inactive'],
    ]);

    $this->actingAs($admin)->get(route('settings.logs.index'))
        ->assertOk()
        ->assertSee('Documentos: Certidão FGTS.pdf', false)
        ->assertSee('Não identificado', false)
        ->assertSee('Motivo: usuário inativo', false)
        ->assertDontSee('x</span>', false);
});

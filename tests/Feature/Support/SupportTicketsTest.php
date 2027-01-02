<?php

use App\Enums\SupportTicketStatus;
use App\Mail\SupportTicketAnswered;
use App\Mail\SupportTicketReceived;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\NavigationBadges;
use Illuminate\Support\Facades\Mail;

/*
| Chamados de suporte (ADR-0028).
*/

beforeEach(function () {
    Mail::fake();
    $this->company = Company::factory()->create(['name' => 'Alvorada & Cia']);
    $this->user = memberFor($this->company, attributes: ['name' => 'Marina Souza']);
    $this->platform = platformAdmin(['name' => 'Dono da Plataforma', 'email' => 'dono@exemplo.com.br']);
});

function ticketBy(User $user, array $attributes = []): SupportTicket
{
    return SupportTicket::factory()->by($user)->create($attributes);
}

function freshTicket(SupportTicket $ticket): SupportTicket
{
    return SupportTicket::query()->withoutGlobalScope('company')->findOrFail($ticket->id);
}

it('lets any company user open a ticket and warns the support by e-mail', function () {
    $response = $this->actingAs($this->user)->withHeader('User-Agent', 'Navegador X')->post(route('support-tickets.store'), [
        'subject' => "Não consigo clicar\nem \"Salvar\"",
        'body' => 'O botão "Salvar" não responde & a tela fica parada.',
        'page' => '/tenders',
        'company_id' => 999,
        'status' => 'closed',
    ]);

    $ticket = SupportTicket::query()->sole();
    $response->assertRedirect(route('support-tickets.show', $ticket));

    expect($ticket->company_id)->toBe($this->company->id)
        ->and($ticket->user_id)->toBe($this->user->id)
        ->and($ticket->subject)->toBe('Não consigo clicar em "Salvar"')
        ->and($ticket->status)->toBe(SupportTicketStatus::Open)
        ->and($ticket->page)->toBe('/tenders')
        ->and($ticket->user_agent)->toBe('Navegador X')
        ->and($ticket->messages()->sole()->from_support)->toBeFalse();

    Mail::assertQueued(SupportTicketReceived::class, function (SupportTicketReceived $mail) use ($ticket) {
        $mail->assertSeeInText('O botão "Salvar" não responde & a tela fica parada.', false);
        $mail->assertSeeInText('Alvorada & Cia', false);
        $mail->assertSeeInText(route('admin.support-tickets.show', $ticket->uuid), false);

        return $mail->hasTo('dono@exemplo.com.br');
    });
    Mail::assertQueuedCount(1);
});

it('sends the warning to EHDA_SUPPORT_EMAIL when it is set', function () {
    config(['ehda.support_email' => 'suporte@exemplo.com.br']);

    $this->actingAs($this->user)->post(route('support-tickets.store'), ['subject' => 'Ajuda', 'body' => 'Preciso de ajuda aqui.']);

    Mail::assertQueued(SupportTicketReceived::class, fn ($mail) => $mail->hasTo('suporte@exemplo.com.br') && ! $mail->hasTo('dono@exemplo.com.br'));
});

it('validates the ticket and the reply', function () {
    $ticket = ticketBy($this->user);
    $this->actingAs($this->user);

    $this->post(route('support-tickets.store'), ['subject' => '', 'body' => 'curto'])->assertSessionHasErrors(['subject', 'body']);
    $this->post(route('support-tickets.reply', $ticket), ['body' => ''])->assertSessionHasErrors('body');
    expect(SupportTicket::query()->count())->toBe(1);
});

it('fills in the screen the user came from, only for this site', function () {
    $this->actingAs($this->user);

    $this->get(route('support-tickets.index'), ['referer' => url('/tenders').'?q=segredo'])
        ->assertSee(route('support-tickets.create', ['page' => '/tenders']), false)->assertDontSee('segredo');
    $this->get(route('support-tickets.create', ['page' => '/tenders']))->assertSee('value="/tenders"', false);
    $this->get(route('support-tickets.create'), ['referer' => 'https://outro.com/x'])->assertOk()->assertDontSee('value="/x"', false);
});

it('isolates tickets: other company 404, colleague 403, company admin sees all', function () {
    $other = memberFor();
    $theirs = ticketBy($other, ['subject' => 'Assunto da outra empresa']);
    $mine = ticketBy($this->user, ['subject' => 'Meu assunto']);
    $colleague = memberFor($this->company);
    $admin = companyAdminFor($this->company);

    $routes = fn (SupportTicket $ticket) => [
        ['get', route('support-tickets.show', $ticket), []],
        ['post', route('support-tickets.reply', $ticket), ['body' => 'Olá']],
        ['patch', route('support-tickets.close', $ticket), []],
    ];

    foreach ($routes($theirs) as [$method, $url, $data]) {
        $this->actingAs($admin)->{$method}($url, $data)->assertNotFound();
    }
    foreach ($routes($mine) as [$method, $url, $data]) {
        $this->actingAs($colleague)->{$method}($url, $data)->assertForbidden();
        $this->actingAs($this->platform)->{$method}($url, $data)->assertNotFound();
    }

    $this->actingAs($admin)->get(route('support-tickets.index'))->assertSee('Meu assunto')->assertDontSee('Assunto da outra empresa');
    $this->actingAs($colleague)->get(route('support-tickets.index'))->assertDontSee('Meu assunto');
    $this->actingAs($admin)->get(route('support-tickets.show', $mine))->assertOk();

    expect(freshTicket($theirs)->status)->toBe(SupportTicketStatus::Open)
        ->and(SupportTicketMessage::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('hides the platform queue from company users', function () {
    $ticket = ticketBy($this->user);
    $this->actingAs(companyAdminFor($this->company));

    $this->get(route('admin.support-tickets.show', $ticket->uuid))->assertNotFound();
    $this->post(route('admin.support-tickets.reply', $ticket->uuid), ['body' => 'Olá'])->assertNotFound();
    $this->patch(route('admin.support-tickets.close', $ticket->uuid))->assertNotFound();
    expect(freshTicket($ticket)->status)->toBe(SupportTicketStatus::Open);
});

it('shows every company in the platform queue, waiting ones first, with a counter', function () {
    ticketBy($this->user, ['subject' => 'Já respondido', 'status' => SupportTicketStatus::Answered, 'last_message_at' => now()]);
    ticketBy(memberFor(), ['subject' => 'Esperando você', 'last_message_at' => now()->subDay()]);

    $this->actingAs($this->platform)->get(route('admin.support-tickets.index'))->assertOk()
        ->assertSeeInOrder(['Esperando você', 'Já respondido'])->assertSee('Alvorada & Cia')->assertSee('<span class="nav-badge">1</span>', false);
    $this->get(route('admin.support-tickets.index', ['status' => 'answered']))->assertSee('Já respondido')->assertDontSee('Esperando você');
    $this->get(route('admin.support-tickets.index', ['status' => 'x']))->assertOk();
    $this->get('/admin/chamados/'.Str::uuid())->assertNotFound();
});

it('runs the conversation: support answers, the requester is warned and replies', function () {
    $ticket = ticketBy($this->user);

    $this->actingAs($this->platform)->post(route('admin.support-tickets.reply', $ticket->uuid), ['body' => 'Já corrigi, teste de novo.'])
        ->assertRedirect(route('admin.support-tickets.show', $ticket->uuid));

    expect(freshTicket($ticket)->status)->toBe(SupportTicketStatus::Answered);
    Mail::assertQueued(SupportTicketAnswered::class, function (SupportTicketAnswered $mail) {
        $mail->assertDontSeeInText('Já corrigi');

        return $mail->hasTo($this->user->email);
    });

    // A empresa nunca vê o nome do admin da plataforma: nem na conversa nem na auditoria.
    $log = AuditLog::query()->where('action', 'support_ticket_messages.created')->sole();
    expect($log->meta['via'])->toBe('platform')->and($log->company_id)->toBe($this->company->id)->and(json_encode($log->meta))->not->toContain('corrigi');

    $this->actingAs($this->user);
    expect(app(NavigationBadges::class)->resolve('support.unread', $this->user))->toBe(1);
    $this->get(route('support-tickets.show', $ticket))->assertSee('Já corrigi, teste de novo.')->assertSee('Suporte')->assertDontSee('Dono da Plataforma');
    expect(app(NavigationBadges::class)->resolve('support.unread', $this->user))->toBeNull();

    $this->post(route('support-tickets.reply', $ticket), ['body' => 'Ainda não funciona.'])->assertSessionHasNoErrors();
    expect(freshTicket($ticket)->status)->toBe(SupportTicketStatus::Open);
    Mail::assertQueued(SupportTicketReceived::class, 1);
});

it('keeps the unread mark when a company admin reads the ticket of someone else', function () {
    $ticket = ticketBy($this->user, ['unread_by_requester' => true]);

    $this->actingAs(companyAdminFor($this->company))->get(route('support-tickets.show', $ticket))->assertOk();

    expect(freshTicket($ticket)->unread_by_requester)->toBeTrue();
});

it('closes from both sides and refuses new messages', function () {
    $first = ticketBy($this->user);
    $second = ticketBy($this->user);

    $this->actingAs($this->user)->patch(route('support-tickets.close', $first))->assertRedirect();
    $this->post(route('support-tickets.reply', $first), ['body' => 'Mais uma coisa'])->assertSessionHasErrors('body');
    $this->get(route('support-tickets.show', $first))->assertSee('abra um novo chamado')->assertDontSee('name="body"', false);

    $this->actingAs($this->platform)->patch(route('admin.support-tickets.close', $second->uuid))->assertRedirect();
    $this->post(route('admin.support-tickets.reply', $second->uuid), ['body' => 'Olá'])->assertSessionHasErrors('body');

    expect(freshTicket($second)->closed_at)->not->toBeNull()
        ->and(SupportTicketMessage::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('does not e-mail a requester who can no longer sign in, and offers no access as them', function () {
    $ticket = ticketBy($this->user);
    $this->user->forceFill(['active' => false])->save();

    $this->actingAs($this->platform)->post(route('admin.support-tickets.reply', $ticket->uuid), ['body' => 'Olá'])->assertRedirect();
    $this->get(route('admin.support-tickets.show', $ticket->uuid))->assertOk()->assertDontSee('Acessar como');

    Mail::assertNothingQueued();
});

it('still shows a ticket whose author was removed', function () {
    $ticket = ticketBy($this->user);
    $this->user->delete();

    $this->actingAs($this->platform)->get(route('admin.support-tickets.index'))->assertOk()->assertSee('Usuário removido');
    $this->get(route('admin.support-tickets.show', $ticket->uuid))->assertOk();
});

it('hides and blocks the tickets during the support access', function () {
    $this->actingAs($this->platform)->post(route('support.impersonation.start', [$this->company, $this->user]));

    $this->get(route('dashboard'))->assertOk()->assertDontSee(route('support-tickets.index'), false);
    $this->get(route('support-tickets.index'))->assertForbidden();
});

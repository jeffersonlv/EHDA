<?php

use App\Enums\TenderStatus;
use App\Models\Company;
use App\Models\Tender;
use App\Models\TenderPushReminder;
use App\Models\User;
use App\Notifications\PushTestNotification;
use App\Notifications\TenderSessionSoon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/*
| ADR-0021 — avisos de Web Push antes da sessão do edital: opt-in do próprio navegador, um aviso por usuário e
| edital, só para quem tem inscrição e só para a empresa dona do edital (isolamento A × B).
*/

beforeEach(function () {
    Notification::fake();
    config(['webpush.vapid.public_key' => 'BPublicTestKey', 'webpush.vapid.private_key' => 'PrivateTestKey', 'ehda.push.lead_hours' => 2]);
    $this->travelTo(CarbonImmutable::parse('2026-12-02 08:30:00', 'America/Sao_Paulo'));
});

function pushPayload(string $suffix = 'a'): array
{
    return [
        'endpoint' => "https://push.example.test/send/{$suffix}",
        'keys' => ['p256dh' => "p256-{$suffix}", 'auth' => "auth-{$suffix}"],
    ];
}

/**
 * Edital da empresa com sessão daqui a $minutes minutos (em UTC, como o sistema grava).
 */
function sessionSoonTender(Company $company, string $tag, int $minutes = 60, TenderStatus $status = TenderStatus::Scheduled): Tender
{
    $w = cadastrosFor($company, $tag);

    return Tender::factory()->forPublicBody($w['publicBody'])->create([
        'number' => "EDT {$tag}",
        'session_at' => now('UTC')->addMinutes($minutes),
        'status' => $status,
        'status_pending' => false,
    ]);
}

it('liga o aviso para o próprio usuário e guarda a inscrição só na conta da sessão', function () {
    $company = Company::factory()->create();
    $user = User::factory()->create(['company_id' => $company->id]);

    $this->actingAs($user)->postJson(route('account.push.store'), pushPayload('a'))->assertNoContent();

    expect($user->pushSubscriptions()->where('endpoint', 'https://push.example.test/send/a')->exists())->toBeTrue();
});

it('recusa inscrição sem endpoint https ou sem chaves', function () {
    $company = Company::factory()->create();
    $user = User::factory()->create(['company_id' => $company->id]);

    $this->actingAs($user)->postJson(route('account.push.store'), ['endpoint' => 'http://insecure.test/x'])->assertUnprocessable();
    expect($user->pushSubscriptions()->count())->toBe(0);
});

it('não deixa um usuário remover a inscrição de outro, nem de outra empresa', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $userA = User::factory()->create(['company_id' => $a->id]);
    $userB = User::factory()->create(['company_id' => $b->id]);

    $this->actingAs($userA)->postJson(route('account.push.store'), pushPayload('a'))->assertNoContent();

    $this->actingAs($userB)->deleteJson(route('account.push.destroy'), ['endpoint' => 'https://push.example.test/send/a'])->assertNoContent();

    expect($userA->pushSubscriptions()->count())->toBe(1);
});

it('avisa só quem tem inscrição, uma vez, e só da empresa dona do edital', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $tender = sessionSoonTender($a, 'A');

    $ana = User::factory()->create(['company_id' => $a->id]);
    $bruno = User::factory()->create(['company_id' => $a->id]);
    $sem = User::factory()->create(['company_id' => $a->id]);
    $outra = User::factory()->create(['company_id' => $b->id]);

    $ana->updatePushSubscription('https://push.example.test/send/ana', 'k1', 't1');
    $bruno->updatePushSubscription('https://push.example.test/send/bruno', 'k2', 't2');
    $outra->updatePushSubscription('https://push.example.test/send/outra', 'k3', 't3');

    $this->artisan('ehda:send-tender-reminders')->assertSuccessful();

    Notification::assertSentTo($ana, TenderSessionSoon::class);
    Notification::assertSentTo($bruno, TenderSessionSoon::class);
    Notification::assertNotSentTo($outra, TenderSessionSoon::class);
    Notification::assertNotSentTo($sem, TenderSessionSoon::class);

    // Segunda execução do cron: nada novo para o mesmo edital.
    $this->artisan('ehda:send-tender-reminders')->assertSuccessful();
    Notification::assertSentToTimes($ana, TenderSessionSoon::class, 1);
    expect(TenderPushReminder::withoutGlobalScopes()->where('tender_id', $tender->getKey())->count())->toBe(2);
});

it('não avisa fora da janela, de edital que não está agendado, nem de usuário desativado', function () {
    $company = Company::factory()->create();
    $longe = sessionSoonTender($company, 'Longe', minutes: 60 * 10);
    $pendente = sessionSoonTender($company, 'Pendente', minutes: 30, status: TenderStatus::Pending);
    $perto = sessionSoonTender($company, 'Perto', minutes: 30);

    $ativo = User::factory()->create(['company_id' => $company->id]);
    $inativo = User::factory()->inactive()->create(['company_id' => $company->id]);
    $ativo->updatePushSubscription('https://push.example.test/send/ativo', 'k1', 't1');
    $inativo->updatePushSubscription('https://push.example.test/send/inativo', 'k2', 't2');

    $this->artisan('ehda:send-tender-reminders');

    Notification::assertSentToTimes($ativo, TenderSessionSoon::class, 1);
    expect(TenderPushReminder::withoutGlobalScopes()->where('tender_id', $perto->getKey())->where('user_id', $ativo->getKey())->exists())->toBeTrue();
    Notification::assertNotSentTo($inativo, TenderSessionSoon::class);
    expect(TenderPushReminder::withoutGlobalScopes()->where('tender_id', $longe->getKey())->exists())->toBeFalse();
    expect(TenderPushReminder::withoutGlobalScopes()->where('tender_id', $pendente->getKey())->exists())->toBeFalse();
});

it('não envia nada sem chaves VAPID', function () {
    config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);
    $company = Company::factory()->create();
    sessionSoonTender($company, 'Sem chave');
    $user = User::factory()->create(['company_id' => $company->id]);
    $user->updatePushSubscription('https://push.example.test/send/sem', 'k', 't');

    $this->artisan('ehda:send-tender-reminders')->assertSuccessful();

    Notification::assertNothingSent();
});

it('envia um aviso de teste só para as inscrições do próprio usuário', function () {
    $company = Company::factory()->create();
    $outra = Company::factory()->create();
    $user = User::factory()->create(['company_id' => $company->id]);
    $vizinho = User::factory()->create(['company_id' => $outra->id]);
    $user->updatePushSubscription('https://push.example.test/send/teste', 'k', 't');

    $this->actingAs($user)->post(route('account.push.test'))->assertSessionHas('status');

    Notification::assertSentTo($user, PushTestNotification::class);
    Notification::assertNotSentTo($vizinho, PushTestNotification::class);
});

it('avisa quando o usuário ainda não tem inscrição para testar', function () {
    $company = Company::factory()->create();
    $user = User::factory()->create(['company_id' => $company->id]);

    $this->actingAs($user)->post(route('account.push.test'))->assertSessionHas('error');

    Notification::assertNothingSent();
});

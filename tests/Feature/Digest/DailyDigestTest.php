<?php

use App\Enums\CompanyStatus;
use App\Jobs\SendDailyDigest;
use App\Mail\DailyDigest;
use App\Mail\MailTestMessage;
use App\Models\AuditLog;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Document;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Tender;
use App\Models\User;
use App\Services\Dashboard\DashboardData;
use App\Services\Digest\DigestBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/*
| A03b — resumo diário por e-mail: mesmas fontes do painel, hora local por empresa, idempotente, só o que o perfil vê,
| nunca valores de compra/margem, cancelamento por URL assinada.
*/

beforeEach(function () {
    Mail::fake();
    // Quarta-feira 02/12/2026, 08:30 em São Paulo (11:30 UTC; em Dublin, 11:30).
    $this->travelTo(CarbonImmutable::parse('2026-12-02 08:30:00', 'America/Sao_Paulo'));
});

/**
 * Uma fonte de cada tipo, com valores de compra "reconhecíveis" (777,77 · 333,33 · 1.851,84) que NUNCA podem ir ao e-mail.
 */
function digestWorld(Company $company, string $tag = 'A'): void
{
    $w = cadastrosFor($company, $tag);
    $local = CarbonImmutable::now($company->timezone());

    Tender::factory()->forPublicBody($w['publicBody'])->scheduled(3)->create(['number' => "SES {$tag}"]);
    Tender::factory()->forPublicBody($w['publicBody'])->pendingSession(2)->create(['number' => "PEN {$tag}"]);
    Quote::factory()->forSupplier($w['supplier'], $w['contact'])->create(['product_id' => $w['product']->id, 'requested_at' => $local->subDays(10)->toDateString()]);
    Document::factory()->create(['company_id' => $company->id, 'name' => "Vencido {$tag}", 'valid_until' => $local->subDays(4)->toDateString()]);

    $tender = Tender::factory()->forPublicBody($w['publicBody'])->scheduled(40)->create(['number' => "EMP {$tag}"]);
    $note = CommitmentNote::factory()->forTender($tender)->create(['issued_at' => $local->toDateString(), 'amount' => '1851.84']);
    $line = CommitmentNoteItem::factory()->forNote($note)->create();
    Purchase::factory()->forItem($line)->forSupplier($w['supplier'])->create([
        'unit_cost' => '777.77', 'freight' => '333.33', 'delivery_days' => 5, 'purchased_at' => $local->subDays(8)->toDateString(), 'delivery_due_at' => $local->subDays(3)->toDateString(),
    ]);
}

function sentTo(string $email)
{
    return Mail::sent(DailyDigest::class, fn (DailyDigest $m) => $m->hasTo($email));
}

it('sends one digest built from the dashboard sources, with links, summary and no purchase or margin values', function () {
    $company = Company::factory()->create();
    digestWorld($company);
    $admin = companyAdminFor($company, ['email' => 'ana@example.test']);

    $this->artisan('ehda:send-digests')->assertSuccessful();

    Mail::assertSent(DailyDigest::class, 1);
    Mail::assertSent(DailyDigest::class, function (DailyDigest $mail) use ($admin) {
        $html = $mail->render();
        // Links assinados trazem hexadecimal aleatório (pode casar com "1851"): o valor de compra é checado fora de href/src.
        $text = preg_replace('/(href|src)="[^"]*"/i', '', $html);

        expect($mail->hasTo($admin->email))->toBeTrue()
            ->and($html)->toContain('SES A')->toContain('PEN A')->toContain('Vencido A')->toContain('EMP A')
            ->toContain('Sessões nos próximos 7 dias')->toContain('Orçamentos')->toContain('/tenders/')
            ->toContain('/digest/unsubscribe/')->toContain('signature=')
            ->and($text)->not->toContain('777')->not->toContain('333,33')->not->toContain('1.851')->not->toContain('1851')
            ->and($mail->headers()->text['List-Unsubscribe'])->toContain('/digest/unsubscribe/');

        return true;
    });
});

it('is idempotent: running the command twice, or again later the same local day, sends one digest; the next day sends another', function () {
    $company = Company::factory()->create();
    digestWorld($company);
    companyAdminFor($company);

    $this->artisan('ehda:send-digests')->assertSuccessful();
    $this->artisan('ehda:send-digests')->assertSuccessful();
    $this->travel(2)->hours(); // 10:30 locais: ainda dentro da janela, mesmo dia
    $this->artisan('ehda:send-digests')->assertSuccessful();

    Mail::assertSent(DailyDigest::class, 1);

    $this->travelTo(CarbonImmutable::parse('2026-12-03 08:05:00', 'America/Sao_Paulo'));
    $this->artisan('ehda:send-digests')->assertSuccessful();
    $this->artisan('ehda:send-digests')->assertSuccessful();

    Mail::assertSent(DailyDigest::class, 2);
});

it('sends at the fixed local hour of each company timezone and not outside the window', function () {
    $sp = Company::factory()->create();
    $dublin = Company::factory()->create();
    $dublin->updateSettings(['timezone' => 'Europe/Dublin']);
    digestWorld($sp, 'SP');
    digestWorld($dublin, 'DUB');
    companyAdminFor($sp, ['email' => 'sp@example.test']);
    companyAdminFor($dublin, ['email' => 'dub@example.test']);

    // 11:30 UTC: 08:30 em São Paulo (dentro da janela 8–11) e 11:30 em Dublin (fora).
    $this->artisan('ehda:send-digests')->assertSuccessful();

    expect(sentTo('sp@example.test'))->toHaveCount(1)->and(sentTo('dub@example.test'))->toHaveCount(0);

    // 08:10 UTC: 08:10 em Dublin entra; São Paulo (05:10) ainda não.
    $this->travelTo(CarbonImmutable::parse('2026-12-03 08:10:00', 'UTC'));
    $this->artisan('ehda:send-digests')->assertSuccessful();

    expect(sentTo('dub@example.test'))->toHaveCount(1)->and(sentTo('sp@example.test'))->toHaveCount(1);

    // Antes da hora (07:59 locais) nada sai.
    $this->travelTo(CarbonImmutable::parse('2026-12-04 07:59:00', 'UTC'));
    $this->artisan('ehda:send-digests')->assertSuccessful();

    expect(sentTo('dub@example.test'))->toHaveCount(1);
});

it('does not email inactive users, users of suspended companies, opted-out users or platform admins', function () {
    $company = Company::factory()->create();
    $suspended = Company::factory()->create();
    digestWorld($company);
    digestWorld($suspended, 'SUS');
    companyAdminFor($company, ['email' => 'ok@example.test']);
    companyAdminFor($company, ['email' => 'inactive@example.test', 'active' => false]);
    companyAdminFor($company, ['email' => 'optout@example.test', 'digest_enabled' => false]);
    companyAdminFor($suspended, ['email' => 'suspended@example.test']);
    platformAdmin(['email' => 'platform@example.test']);
    $suspended->forceFill(['status' => CompanyStatus::Suspended])->save();

    $this->artisan('ehda:send-digests')->assertSuccessful();

    Mail::assertSent(DailyDigest::class, 1);
    expect(sentTo('ok@example.test'))->toHaveCount(1);
});

it('re-checks the user at send time: opting out after the claim sends nothing', function () {
    $company = Company::factory()->create();
    digestWorld($company);
    $user = companyAdminFor($company);
    Queue::fake();

    $this->artisan('ehda:send-digests')->assertSuccessful();
    Queue::assertPushed(SendDailyDigest::class, 1);

    User::query()->whereKey($user->id)->update(['digest_enabled' => false]);
    (new SendDailyDigest($user->id))->handle(app(DigestBuilder::class));

    Mail::assertNothingSent();
});

it('sends nothing, and reserves no day, when MAIL_MAILER is log', function () {
    config(['mail.default' => 'log']);
    $company = Company::factory()->create();
    digestWorld($company);
    $user = companyAdminFor($company);

    $this->artisan('ehda:send-digests')->expectsOutputToContain('MAIL_MAILER=log')->assertSuccessful();

    Mail::assertNothingSent();
    expect($user->fresh()->digest_sent_on)->toBeNull();
});

it('sends only what the profile can see and skips users with nothing to show', function () {
    $company = Company::factory()->create();
    digestWorld($company);
    $quotesOnly = userWithPermissions($company, ['quotes' => ['view']]);
    $documentsOnly = userWithPermissions($company, ['documents' => ['view']]);
    $nobody = userWithPermissions($company, ['products' => ['view']]);
    $tendersOnly = userWithPermissions($company, ['tenders' => ['view']]);

    $this->artisan('ehda:send-digests')->assertSuccessful();

    $html = fn (User $u) => sentTo($u->email)->first()->render();

    expect(sentTo($nobody->email))->toHaveCount(0)
        ->and($html($quotesOnly))->toContain('Orçamento')->not->toContain('SES A')->not->toContain('Vencido A')->not->toContain('EMP A')
        ->and($html($documentsOnly))->toContain('Vencido A')->not->toContain('SES A')->not->toContain('PEN A')
        ->and($html($tendersOnly))->toContain('SES A')->toContain('PEN A')->not->toContain('Vencido A')->not->toContain('EMP A');
});

it('honours the alert types chosen by the user', function () {
    $company = Company::factory()->create();
    digestWorld($company);
    $admin = companyAdminFor($company);
    $admin->forceFill(['digest_types' => ['documents']])->save();

    $this->artisan('ehda:send-digests')->assertSuccessful();

    $html = sentTo($admin->email)->first()->render();
    expect($html)->toContain('Vencido A')->not->toContain('SES A')->not->toContain('PEN A')->not->toContain('EMP A');
});

it('never mixes data of another company into the digest', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    digestWorld($a, 'AAA');
    digestWorld($b, 'BBB');
    $userA = companyAdminFor($a);
    companyAdminFor($b);

    $this->artisan('ehda:send-digests')->assertSuccessful();

    $html = sentTo($userA->email)->first()->render();
    expect($html)->toContain('SES AAA')->not->toContain('BBB');
});

it('unsubscribes in two steps: the signed GET only asks, the POST turns off only the user of the link', function () {
    $company = Company::factory()->create();
    $user = companyAdminFor($company);
    $other = companyAdminFor($company);
    $url = URL::temporarySignedRoute('digest.unsubscribe', now()->addDays(30), ['user' => $user->uuid]);

    // REV12-03: abrir o link (filtro de e-mail, pré-visualização) não muda nada.
    $this->get($url)->assertOk()->assertSee('Deixar de receber o resumo diário?')->assertSee('method="POST"', false);
    $this->get($url)->assertOk();
    expect($user->fresh()->digest_enabled)->toBeTrue();

    // POST na URL assinada (botão ou "one-click" do cliente de e-mail, sem token CSRF).
    $this->post($url)->assertOk()->assertSee('Resumo diário desligado');

    expect($user->fresh()->digest_enabled)->toBeFalse()->and($other->fresh()->digest_enabled)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'account.digest_unsubscribed')->count())->toBe(1);

    $this->post($url)->assertOk();
    expect(AuditLog::query()->where('action', 'account.digest_unsubscribed')->count())->toBe(1);

    // Sem assinatura, UUID trocado, assinatura sem validade (permanente) ou link vencido: 403 e nada muda.
    $this->post(route('digest.unsubscribe.confirm', ['user' => $other->uuid]))->assertForbidden();
    $this->post(str_replace($user->uuid, $other->uuid, $url))->assertForbidden();
    $this->get(str_replace($user->uuid, $other->uuid, $url))->assertForbidden();
    $fresh = URL::temporarySignedRoute('digest.unsubscribe', now()->addDays(30), ['user' => $other->uuid]);
    $this->travel(31)->days();
    $this->post($fresh)->assertForbidden();
    $this->get($fresh)->assertForbidden();
    $this->travelBack();

    expect($other->fresh()->digest_enabled)->toBeTrue();
    $this->post(URL::temporarySignedRoute('digest.unsubscribe', now()->addDays(30), ['user' => 'nao-existe']))->assertOk();
});

it('puts a 30-day signed link and the one-click headers on the e-mail', function () {
    $company = Company::factory()->create();
    digestWorld($company);
    $user = companyAdminFor($company);

    $this->artisan('ehda:send-digests')->assertSuccessful();

    $mail = sentTo($user->email)->first();
    $headers = $mail->headers()->text;
    expect($headers['List-Unsubscribe-Post'])->toBe('List-Unsubscribe=One-Click')->and($mail->digest['unsubscribe'])->toContain('expires=');
    parse_str((string) parse_url($mail->digest['unsubscribe'], PHP_URL_QUERY), $query);
    expect((int) $query['expires'])->toBe(now()->addDays(30)->getTimestamp());
});

it('releases the reserved day when the job fails for good and re-enqueues exactly once on the next run (REV12-01)', function () {
    $company = Company::factory()->create();
    digestWorld($company);
    $user = companyAdminFor($company);

    $this->app->bind(DigestBuilder::class, fn () => new class(app(DashboardData::class)) extends DigestBuilder
    {
        public function build(User $user): ?array
        {
            throw new RuntimeException('SMTP fora');
        }
    });

    // Fila síncrona: a falha chama failed() e sobe; o scheduler a captura e a reserva volta a nulo.
    $this->artisan('ehda:send-digests')->assertSuccessful();
    expect($user->fresh()->digest_sent_on)->toBeNull();
    Mail::assertNothingSent();

    $this->app->forgetInstance(DigestBuilder::class);
    $this->app->offsetUnset(DigestBuilder::class);
    $this->app->bind(DigestBuilder::class, fn () => new DigestBuilder(app(DashboardData::class)));

    $this->artisan('ehda:send-digests')->assertSuccessful();
    $this->artisan('ehda:send-digests')->assertSuccessful();

    expect(sentTo($user->email))->toHaveCount(1)->and($user->fresh()->digest_sent_on?->toDateString())->toBe('2026-12-02');
});

it('releases the day through failed(), when the mailer turns to log and only for the reserved date', function () {
    $company = Company::factory()->create();
    $user = companyAdminFor($company);
    User::query()->whereKey($user->id)->update(['digest_sent_on' => '2026-12-02']);

    // Reserva de outro dia não é tocada.
    (new SendDailyDigest($user->id, '2026-12-01', 0))->failed(new RuntimeException('x'));
    expect($user->fresh()->digest_sent_on?->toDateString())->toBe('2026-12-02');

    (new SendDailyDigest($user->id, '2026-12-02', 0))->failed(new RuntimeException('x'));
    expect($user->fresh()->digest_sent_on)->toBeNull();

    User::query()->whereKey($user->id)->update(['digest_sent_on' => '2026-12-02']);
    config(['mail.default' => 'log']);
    (new SendDailyDigest($user->id, '2026-12-02', 0))->handle(app(DigestBuilder::class));
    expect($user->fresh()->digest_sent_on)->toBeNull();
});

it('does not send on a day already reserved, even after a company timezone change (documented one-day skip, REV12-06)', function () {
    $company = Company::factory()->create();
    digestWorld($company);
    $user = companyAdminFor($company);
    User::query()->whereKey($user->id)->update(['digest_sent_on' => '2026-12-03']);

    $this->artisan('ehda:send-digests')->assertSuccessful();

    Mail::assertNothingSent();
});

it('shows names with &, apostrophes, tags and line breaks literally in the text part and escaped in the HTML (REV12-04)', function () {
    $company = Company::factory()->create();
    $w = cadastrosFor($company, 'T');
    Document::factory()->create(['company_id' => $company->id, 'name' => "Certidão D'água & <b>Cia</b>\nlinha2", 'valid_until' => CarbonImmutable::now($company->timezone())->subDays(2)->toDateString()]);
    $user = companyAdminFor($company, ['name' => "Ana <script> & O'Neil"]);

    $this->artisan('ehda:send-digests')->assertSuccessful();

    $mail = sentTo($user->email)->first();
    $text = $mail->plainText();
    $html = $mail->render();
    expect($text)->toContain("Certidão D'água & <b>Cia</b> linha2")->toContain("Ana <script> & O'Neil")->not->toContain('&amp;')->not->toContain('&#039;')
        ->and($html)->toContain('D&#039;água &amp; &lt;b&gt;Cia&lt;/b&gt; linha2')->not->toContain('<script>');
});

it('filters by alert type before the dashboard cap so disabled types do not take the slots (REV12-05)', function () {
    $company = Company::factory()->create();
    $w = cadastrosFor($company, 'F');
    $local = CarbonImmutable::now($company->timezone());

    for ($i = 1; $i <= 12; $i++) {
        Tender::factory()->forPublicBody($w['publicBody'])->scheduled(3)->create(['number' => "SES F{$i}"]);
    }

    Document::factory()->create(['company_id' => $company->id, 'name' => 'Doc F1', 'valid_until' => $local->addDays(3)->toDateString()]);
    Document::factory()->create(['company_id' => $company->id, 'name' => 'Doc F2', 'valid_until' => $local->addDays(4)->toDateString()]);
    $user = companyAdminFor($company);
    $user->forceFill(['digest_types' => ['documents']])->save();

    $this->artisan('ehda:send-digests')->assertSuccessful();

    $alerts = sentTo($user->email)->first()->digest['alerts'];
    expect(collect($alerts)->pluck('title')->all())->toBe(['Doc F1', 'Doc F2']);
});

it('requires --confirm to send the test message outside the sender domain (REV12-07)', function () {
    config(['mail.from.address' => 'ehda@uailabs.net', 'mail.default' => 'array']);

    $this->artisan('ehda:mail-test', ['email' => 'qa@gmail.com'])->assertFailed();
    Mail::assertNothingSent();

    $this->artisan('ehda:mail-test', ['email' => 'qa@gmail.com', '--confirm' => true])->assertSuccessful();
    $this->artisan('ehda:mail-test', ['email' => 'qa@uailabs.net'])->assertSuccessful();
    Mail::assertSent(MailTestMessage::class, 2);
});

it('lets each user edit only their own alert preferences, and keeps choices for types the profile cannot see', function () {
    $company = Company::factory()->create();
    $limited = userWithPermissions($company, ['quotes' => ['view'], 'documents' => ['view']]);
    $other = companyAdminFor($company);

    $this->actingAs($limited)->get(route('account.alerts.edit'))->assertOk()->assertSee('Orçamentos sem resposta')->assertSee('Documentações vencendo')->assertDontSee('Sessões nos próximos');

    $this->actingAs($limited)->put(route('account.alerts.update'), ['enabled' => '1', 'types' => ['quotes', 'sessions'], 'user_id' => $other->id])
        ->assertRedirect(route('account.alerts.edit'))->assertSessionHas('status');

    $limited->refresh();
    // "sessions" não é visível ao perfil: ignorado na entrada, mas o valor anterior (ligado) dos tipos invisíveis é mantido.
    expect($limited->digest_enabled)->toBeTrue()->and($limited->digest_types)->toBe(['sessions', 'pending', 'quotes', 'deliveries'])
        ->and($other->fresh()->digest_types)->toBeNull();

    $this->actingAs($limited)->put(route('account.alerts.update'), [])->assertRedirect();
    expect($limited->fresh()->digest_enabled)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'account.digest_updated')->where('user_id', $limited->id)->count())->toBe(2);

    $this->actingAs($limited)->put(route('account.alerts.update'), ['types' => ['bogus']])->assertSessionHasErrors('types.0');
});

it('hides the alert preferences from guests and the platform admin', function () {
    $this->get(route('account.alerts.edit'))->assertRedirect(route('login'));
    $this->actingAs(platformAdmin())->get(route('account.alerts.edit'))->assertNotFound();
});

it('sends a plain test message with ehda:mail-test and refuses invalid addresses and the log mailer', function () {
    $this->artisan('ehda:mail-test', ['email' => 'not-an-email'])->assertFailed();

    config(['mail.default' => 'log']);
    $this->artisan('ehda:mail-test', ['email' => 'qa@example.test', '--confirm' => true])->expectsOutputToContain('MAIL_MAILER=log')->assertFailed();

    config(['mail.default' => 'array']);
    $this->artisan('ehda:mail-test', ['email' => 'qa@example.test', '--confirm' => true])->expectsOutputToContain('qa@example.test')->assertSuccessful();

    Mail::assertSent(MailTestMessage::class, fn (MailTestMessage $m) => $m->hasTo('qa@example.test'));
});

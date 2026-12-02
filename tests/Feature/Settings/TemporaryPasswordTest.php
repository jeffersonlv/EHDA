<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Services\Auth\PasswordManager;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

/*
| M6b, 5.3: senha provisória mostrada uma vez, só o hash no banco, troca obrigatória, expiração em 7 dias.
*/

function createUserAs(User $admin, array $body = []): array
{
    $company = $admin->company;
    $payload = array_merge(['name' => 'Novo Usuário', 'email' => 'novo@empresa-a.test', 'role' => roleOf($company, 'operator')->uuid], $body);

    $test = test();
    $test->actingAs($admin)->post(route('settings.users.store'), $payload)->assertRedirect(route('settings.users.credentials'));
    $page = $test->actingAs($admin)->get(route('settings.users.credentials'));
    $page->assertOk();

    preg_match('/<code[^>]*>([^<]+)<\/code>/', $page->getContent(), $match);

    return [$page, trim($match[1] ?? ''), User::where('email', $payload['email'])->firstOrFail()];
}

it('shows the temporary password once, without caching, and stores only the hash', function () {
    $admin = companyAdminFor();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message.json_encode($event->context);
    });

    [$page, $password, $user] = createUserAs($admin);

    $page->assertHeader('Cache-Control')->assertSee('novo@empresa-a.test')->assertSee($password, false);
    expect($page->headers->get('Cache-Control'))->toContain('no-store')
        ->and($password)->toHaveLength(14)
        ->and($password)->not->toMatch('/[0O1lI]/')
        ->and($password)->toMatch('/[A-Z]/')->toMatch('/[a-z]/')->toMatch('/[2-9]/')
        ->and($user->password)->not->toContain($password)
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->temporary_password_expires_at->isBetween(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue()
        ->and($user->active)->toBeTrue();

    // Recarregar não mostra: volta à lista, sem a senha.
    $reload = $this->actingAs($admin)->get(route('settings.users.credentials'));
    $reload->assertRedirect(route('settings.users.index'));
    $this->actingAs($admin)->followingRedirects()->get(route('settings.users.credentials'))->assertDontSee($password, false);
    $this->actingAs($admin)->get(route('settings.users.index'))->assertDontSee($password, false);
    $this->actingAs($admin)->get(route('settings.users.edit', $user))->assertDontSee($password, false);

    // Nunca em auditoria nem em log.
    expect(json_encode(AuditLog::all()->toArray()))->not->toContain($password)
        ->and(AuditLog::where('action', 'users.created')->where('company_id', $admin->company_id)->exists())->toBeTrue()
        ->and(json_encode($logged))->not->toContain($password);
});

it('keeps the password encrypted inside the session flash', function () {
    $admin = companyAdminFor();

    $response = $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'X Y', 'email' => 'xy@empresa-a.test', 'role' => roleOf($admin->company, 'operator')->uuid]);
    $flash = $response->baseResponse->getSession()->get('credential');

    expect($flash['password'])->not->toMatch('/^[A-Za-z0-9]{14}$/');
});

it('generates unambiguous 14 character passwords', function () {
    foreach (range(1, 200) as $i) {
        expect(PasswordManager::generateTemporary())->toMatch('/^[A-HJ-NP-Za-km-z2-9]{14}$/');
    }
});

it('forces the first login through "Minha senha" and blocks every other route', function () {
    $admin = companyAdminFor();
    [, $password, $user] = createUserAs($admin);
    auth()->logout();

    $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect(route('password.change', absolute: false));

    foreach (['/dashboard', '/tenders', '/suppliers', '/settings/users', '/'] as $uri) {
        $this->actingAs($user)->get($uri)->assertRedirect(route('password.change'));
    }
    $this->actingAs($user)->post('/tenders', [])->assertRedirect(route('password.change'));
    $this->actingAs($user)->get(route('password.change'))->assertOk()->assertSee('Troque a sua senha');
    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('login'));
});

it('changes the password, clears the flags and ends the other sessions', function () {
    config(['session.driver' => 'database']);
    $user = memberFor(attributes: ['password' => Hash::make('SenhaProvisoria9')]);
    $other = memberFor();
    app(PasswordManager::class)->issueTemporary($user);
    $user->forceFill(['password' => 'SenhaProvisoria9'])->save();

    foreach ([[$user, 'sessao-outro-aparelho'], [$other, 'sessao-de-outro-usuario']] as [$owner, $id]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);
    }

    $this->actingAs($user)->put(route('password.change.update'), [
        'current_password' => 'SenhaProvisoria9',
        'password' => 'Nova-Senha-Forte-2026',
        'password_confirmation' => 'Nova-Senha-Forte-2026',
    ])->assertRedirect('/dashboard')->assertSessionHasNoErrors();

    $user->refresh();
    expect(Hash::check('Nova-Senha-Forte-2026', $user->password))->toBeTrue()
        ->and(Hash::check('SenhaProvisoria9', $user->password))->toBeFalse()
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->temporary_password_expires_at)->toBeNull()
        ->and($user->password_changed_at)->not->toBeNull()
        ->and(DB::table('sessions')->where('id', 'sessao-outro-aparelho')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'sessao-de-outro-usuario')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'users.password_changed')->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(json_encode(AuditLog::all()->toArray()))->not->toContain('Nova-Senha-Forte-2026');

    $this->actingAs($user)->get('/dashboard')->assertOk();
});

it('validates the password change', function (array $body, string $field) {
    $user = memberFor(attributes: ['password' => Hash::make('Senha-Atual-2026!')]);
    $user->forceFill(['must_change_password' => true])->save();

    $this->actingAs($user)->put(route('password.change.update'), $body)->assertSessionHasErrors($field);
    expect($user->fresh()->must_change_password)->toBeTrue();
})->with([
    'wrong current' => [['current_password' => 'errada', 'password' => 'Nova-Senha-Forte-2026', 'password_confirmation' => 'Nova-Senha-Forte-2026'], 'current_password'],
    'same as current' => [['current_password' => 'Senha-Atual-2026!', 'password' => 'Senha-Atual-2026!', 'password_confirmation' => 'Senha-Atual-2026!'], 'password'],
    'too short' => [['current_password' => 'Senha-Atual-2026!', 'password' => 'Ab1!Ab1!Ab1', 'password_confirmation' => 'Ab1!Ab1!Ab1'], 'password'],
    'weak' => [['current_password' => 'Senha-Atual-2026!', 'password' => 'aaaaaaaaaaaaaaaa', 'password_confirmation' => 'aaaaaaaaaaaaaaaa'], 'password'],
    'not confirmed' => [['current_password' => 'Senha-Atual-2026!', 'password' => 'Nova-Senha-Forte-2026', 'password_confirmation' => 'outra'], 'password'],
]);

it('lets any user change the password voluntarily, platform admin included', function () {
    $member = memberFor();
    $platform = platformAdmin();

    $this->actingAs($member)->get(route('password.change'))->assertOk()->assertSee('Minha senha');
    $this->actingAs($platform)->get(route('password.change'))->assertOk()->assertSee('Minha senha');
    $this->get('/logout')->assertStatus(405);
    auth()->logout();
    $this->get(route('password.change'))->assertRedirect(route('login'));
});

it('blocks login with an expired temporary password and ends an open expired session', function () {
    $admin = companyAdminFor();
    [, $password, $user] = createUserAs($admin);
    auth()->logout();

    $this->travel(8)->days();

    $this->post('/login', ['email' => $user->email, 'password' => $password])->assertSessionHasErrors(['email' => 'A senha provisória venceu. Peça ao administrador uma nova senha provisória.']);
    $this->assertGuest();

    $this->actingAs($user)->get(route('password.change'))->assertRedirect(route('login'));
    $this->assertGuest();

    // Senha errada continua com a mensagem genérica (sem enumerar).
    $this->post('/login', ['email' => $user->email, 'password' => 'errada'])->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
});

it('resets the password as admin: new temporary password once, sessions ended, audited without the secret', function () {
    config(['session.driver' => 'database']);
    $admin = companyAdminFor();
    $target = memberFor($admin->company);
    DB::table('sessions')->insert(['id' => 'sessao-alvo', 'user_id' => $target->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);
    $oldHash = $target->password;

    $this->actingAs($admin)->post(route('settings.users.reset-password', $target))->assertRedirect(route('settings.users.credentials'));
    $page = $this->actingAs($admin)->get(route('settings.users.credentials'))->assertOk();
    preg_match('/<code[^>]*>([^<]+)<\/code>/', $page->getContent(), $match);
    $password = trim($match[1]);
    $target->refresh();

    expect($target->password)->not->toBe($oldHash)
        ->and(Hash::check($password, $target->password))->toBeTrue()
        ->and($target->must_change_password)->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'sessao-alvo')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'users.password_reset_by_admin')->where('company_id', $admin->company_id)->exists())->toBeTrue()
        ->and(json_encode(AuditLog::all()->toArray()))->not->toContain($password);

    $this->actingAs($admin)->get(route('settings.users.credentials'))->assertRedirect(route('settings.users.index'));

    // A própria senha não se redefine por aqui.
    $this->actingAs($admin)->post(route('settings.users.reset-password', $admin))->assertSessionHas('error');
});

it('clears the forced change when the e-mail reset flow completes', function () {
    $admin = companyAdminFor();
    [, , $user] = createUserAs($admin);
    auth()->logout();

    $token = Password::createToken($user);
    $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Outra-Senha-Forte-2026', 'password_confirmation' => 'Outra-Senha-Forte-2026'])
        ->assertRedirect(route('login'));

    expect($user->fresh()->must_change_password)->toBeFalse()->and($user->fresh()->temporary_password_expires_at)->toBeNull();
});

it('throttles password change and admin reset per user', function () {
    $user = memberFor(attributes: ['password' => Hash::make('Senha-Atual-2026!')]);
    $admin = companyAdminFor();
    $target = memberFor($admin->company);

    foreach (range(1, 5) as $i) {
        $this->actingAs($user)->put(route('password.change.update'), ['current_password' => 'errada', 'password' => 'x', 'password_confirmation' => 'x'])->assertSessionHasErrors();
    }
    $this->actingAs($user)->put(route('password.change.update'), ['current_password' => 'errada', 'password' => 'x', 'password_confirmation' => 'x'])->assertTooManyRequests();

    foreach (range(1, 10) as $i) {
        $this->actingAs($admin)->post(route('settings.users.reset-password', $target))->assertRedirect();
    }
    $this->actingAs($admin)->post(route('settings.users.reset-password', $target))->assertTooManyRequests();
});


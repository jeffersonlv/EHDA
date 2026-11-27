<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\Company;
use App\Models\User;
use App\Services\Permissions\PermissionManager;
use App\Services\Permissions\PermissionResolver;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Models\Probe;
use Tests\Fixtures\ProbeRoutes;

/*
| Provas de conceito da revisão de segurança do M0 (docs/modulos/M00-seguranca.md).
| Cada teste descreve o comportamento SEGURO esperado. Os que falham por causa de
| um achado estão marcados com ->skip('SEC-NN'): removam o skip junto com a correção.
| Os demais (sem skip) confirmam itens verificados como OK.
*/

it('SEC-01: answers the same error on reset for unknown e-mail and known e-mail with a bad token', function () {
    $company = Company::factory()->create();
    memberFor($company, 'operator', ['email' => 'existe@empresa.test']);

    $payload = fn (string $email) => [
        'token' => str_repeat('a', 64),
        'email' => $email,
        'password' => 'Nova-Senha#2026',
        'password_confirmation' => 'Nova-Senha#2026',
    ];

    $this->from('/reset-password/x')->post('/reset-password', $payload('existe@empresa.test'))
        ->assertSessionHasErrors('email');
    $knownError = session('errors')->first('email');

    $this->from('/reset-password/x')->post('/reset-password', $payload('nao-existe@empresa.test'))
        ->assertSessionHasErrors('email');

    // Hoje: conhecido => passwords.token; desconhecido => passwords.user (texto diferente).
    expect(session('errors')->first('email'))->toBe($knownError);
})->skip('SEC-01');

it('SEC-02: stops honouring the remember-me cookie after 30 days on the server side', function () {
    $user = memberFor(Company::factory()->create(), 'operator', ['password' => 'Senha-Forte#2026']);

    $login = $this->post('/login', ['email' => $user->email, 'password' => 'Senha-Forte#2026', 'remember' => '1']);
    $recaller = Auth::guard('web')->getRecallerName();
    $decrypted = $login->getCookie($recaller)->getValue();

    // Nova "visita" 31 dias depois: só o cookie remember, sem sessão.
    session()->flush();
    Auth::forgetGuards();
    $this->travel(31)->days();

    // O navegador já descartou o cookie, mas quem o copiou (XSS futuro, máquina compartilhada,
    // backup do perfil do navegador) ainda o reenvia: o servidor não confere a idade do token.
    $this->withCookie($recaller, $decrypted)->get('/dashboard')->assertRedirect(route('login'));
})->skip('SEC-02');

it('SEC-03: does not resolve company records for a request without an authenticated user', function () {
    ProbeRoutes::register();
    $companyB = Company::factory()->create();
    $probe = new Probe(['name' => 'Segredo da B']);
    $probe->company_id = $companyB->id;
    $probe->save();

    // Rota sem "auth" (ex.: download por URL assinada no M1) que esquece a policy.
    Route::middleware('web')->get('/_test/public-probe/{probe}', fn (Probe $probe) => $probe->name);
    app('router')->getRoutes()->refreshNameLookups();

    // Hoje: sem usuário autenticado o escopo global não filtra nada (fail-open) => 200.
    $this->get('/_test/public-probe/'.$probe->uuid)->assertNotFound();
})->skip('SEC-03');

it('SEC-04: refuses to change overrides or status of a user of another company', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $userB = memberFor($companyB, 'operator');
    $adminA = companyAdminFor($companyA);

    $this->actingAs($adminA);
    $manager = app(PermissionManager::class);

    // Hoje: o PermissionManager não confere a empresa do alvo; o Admin da A dá
    // "Excluir Editais" e desativa um usuário da B. User também não tem escopo global,
    // então uma rota /settings/users/{user} do M6 resolveria usuários de qualquer empresa.
    expect(fn () => $manager->setOverride($userB, Module::Tenders, PermissionAction::Delete, PermissionEffect::Allow))
        ->toThrow(LogicException::class);
    expect(fn () => $manager->setActive($userB, false))->toThrow(LogicException::class);
})->skip('SEC-04');

// ---- Itens verificados como OK -------------------------------------------------

it('OK: invalidates a stolen remember-me cookie when the password is reset', function () {
    $user = memberFor(Company::factory()->create(), 'operator', ['password' => 'Senha-Forte#2026']);
    $login = $this->post('/login', ['email' => $user->email, 'password' => 'Senha-Forte#2026', 'remember' => '1']);
    $recaller = Auth::guard('web')->getRecallerName();
    $decrypted = $login->getCookie($recaller)->getValue();
    $this->post('/logout');
    session()->flush();
    Auth::forgetGuards();

    $token = Password::createToken($user->fresh());
    $this->post('/reset-password', [
        'token' => $token, 'email' => $user->email,
        'password' => 'Outra-Senha#2026', 'password_confirmation' => 'Outra-Senha#2026',
    ])->assertRedirect(route('login'));

    session()->flush();
    Auth::forgetGuards();
    $this->withCookie($recaller, $decrypted)->get('/dashboard')->assertRedirect(route('login'));
});

it('OK: a non-admin cannot reach the manage-company gate nor escalate through overrides on himself', function () {
    $operator = memberFor(Company::factory()->create(), 'operator');

    $this->actingAs($operator);

    expect(Gate::allows('manage-company'))->toBeFalse()
        ->and(Gate::allows('financials.view'))->toBeFalse();

    // Mass assignment em User não muda perfil, empresa, admin da plataforma nem ativo.
    expect(fn () => $operator->fill(['role_id' => 1, 'company_id' => 999, 'is_platform_admin' => true, 'active' => true]))
        ->toThrow(MassAssignmentException::class);
});

it('OK: a deactivated user loses the session even with a remember-me cookie', function () {
    $company = Company::factory()->create();
    $user = memberFor($company, 'operator', ['password' => 'Senha-Forte#2026']);
    companyAdminFor($company);
    $login = $this->post('/login', ['email' => $user->email, 'password' => 'Senha-Forte#2026', 'remember' => '1']);
    $recaller = Auth::guard('web')->getRecallerName();
    $decrypted = $login->getCookie($recaller)->getValue();

    User::query()->whereKey($user->id)->update(['active' => false]);
    session()->flush();
    Auth::forgetGuards();
    app(PermissionResolver::class)->forget();

    $this->withCookie($recaller, $decrypted)->get('/dashboard')->assertRedirect(route('login'));
    expect(Auth::check())->toBeFalse();
});

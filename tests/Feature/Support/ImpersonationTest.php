<?php

use App\Enums\CompanyStatus;
use App\Http\Middleware\EnforceImpersonation;
use App\Http\Middleware\SetActingCompany;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\User;
use App\Services\Support\Impersonation;
use App\Support\ActingCompany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| ADR-0016, item 2: "Acessar como" (suporte). Um mundo com duas empresas; o admin da plataforma entra como
| o Admin da empresa A (para ver as telas bloqueadas) ou como o Operador.
*/

function supportWorld(): array
{
    $company = Company::factory()->create(['name' => 'Empresa Alfa']);
    $admin = companyAdminFor($company, ['name' => 'Admin Alfa']);
    $operator = memberFor($company, 'operator', ['name' => 'Operador Alfa']);
    $other = memberFor(null, 'operator', ['name' => 'Operador Beta']);

    return [platformAdmin(['name' => 'Jef Plataforma']), $company, $admin, $operator, $other];
}

function startSupport($test, User $platform, Company $company, User $target)
{
    return $test->actingAs($platform)->post(route('support.impersonation.start', [$company, $target]));
}

it('starts the support access as the chosen user with a fresh session, banner and audit with IP', function () {
    [$platform, $company, , $operator] = supportWorld();
    $before = session()->getId();

    startSupport($this, $platform, $company, $operator)->assertRedirect(route('dashboard'));

    expect(auth()->id())->toBe($operator->id)
        ->and(session()->getId())->not->toBe($before)
        ->and(Impersonation::state()['admin_id'])->toBe($platform->id)
        ->and(auth()->guard('web')->viaRemember())->toBeFalse();

    $page = $this->get(route('dashboard'))->assertOk();
    $page->assertSee('Acesso de suporte:', false)->assertSee('Operador Alfa (Empresa Alfa)', false)->assertSee('Sair do acesso');
    expect($page->getContent())->toContain(route('support.impersonation.end'));

    $log = AuditLog::where('action', 'support.impersonation.started')->firstOrFail();
    expect($log->user_id)->toBe($platform->id)->and($log->company_id)->toBe($company->id)->and($log->subject_id)->toBe($operator->id)
        ->and($log->meta['admin_id'])->toBe($platform->id)->and($log->ip)->not->toBeNull();
});

it('never issues a remember-me cookie for the support access', function () {
    [$platform, $company, , $operator] = supportWorld();

    $response = startSupport($this, $platform, $company, $operator);

    expect(collect($response->headers->getCookies())->contains(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web')))->toBeFalse()
        ->and($operator->fresh()->remember_token)->toBe($operator->remember_token);
});

it('does not show the banner outside the support access', function () {
    [, , , $operator] = supportWorld();

    $this->actingAs($operator)->get(route('dashboard'))->assertOk()->assertDontSee('Acesso de suporte:', false)->assertDontSee('Sair do acesso');
});

it('blocks every restricted route with 403 during the support access', function () {
    [$platform, $company, $admin, $operator] = supportWorld();
    $role = roleOf($company, 'manager');

    startSupport($this, $platform, $company, $admin)->assertRedirect(route('dashboard'));

    $blocked = [
        ['get', route('password.change')],
        ['put', route('password.change.update'), ['current_password' => 'x', 'password' => 'Nova-Senha-123!', 'password_confirmation' => 'Nova-Senha-123!']],
        ['get', route('password.request')],
        ['post', route('password.email'), ['email' => $operator->email]],
        ['get', route('password.reset', 'token')],
        ['post', route('password.store'), ['token' => 'x', 'email' => $operator->email, 'password' => 'Nova-Senha-123!', 'password_confirmation' => 'Nova-Senha-123!']],
        ['get', route('settings.index')],
        ['get', route('settings.users.index')],
        ['get', route('settings.users.create')],
        ['post', route('settings.users.store'), ['name' => 'X', 'email' => 'x@a.test', 'role' => $role->uuid]],
        ['get', route('settings.users.credentials')],
        ['get', route('settings.users.edit', $operator)],
        ['put', route('settings.users.update', $operator), ['name' => 'X', 'role' => $role->uuid]],
        ['patch', route('settings.users.active', $operator), ['active' => 0]],
        ['post', route('settings.users.reset-password', $operator)],
        ['get', route('settings.users.permissions.edit', $operator)],
        ['put', route('settings.users.permissions.update', $operator), ['overrides' => ['suppliers' => ['view' => 'deny']]]],
        ['get', route('settings.roles.index')],
        ['get', route('settings.roles.create')],
        ['post', route('settings.roles.store'), ['name' => 'Novo']],
        ['get', route('settings.roles.edit', $role)],
        ['put', route('settings.roles.update', $role), ['name' => 'Novo']],
        ['delete', route('settings.roles.destroy', $role)],
        ['get', route('settings.company.edit')],
        ['put', route('settings.company.update'), ['document_alert_days' => 20, 'timezone' => 'America/Sao_Paulo']],
        ['get', route('admin.dashboard')],
        ['get', route('admin.companies.edit', $company)],
        ['get', route('admin.companies.users.index', $company)],
        ['post', route('admin.companies.users.reset-password', [$company, $operator])],
        ['post', route('support.impersonation.start', [$company, $operator])],
    ];

    foreach ($blocked as $case) {
        [$method, $url, $data] = $case + [2 => []];
        $this->{$method}($url, $data)->assertForbidden();
    }

    expect($operator->fresh()->active)->toBeTrue()
        ->and(Impersonation::state()['user_id'])->toBe($admin->id);

    // O resto continua funcionando como o usuário acessado.
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('dashboard'))->assertDontSee(route('settings.users.index'), false);
});

it('expires after 60 minutes and returns to the platform admin company page', function () {
    [$platform, $company, , $operator] = supportWorld();
    startSupport($this, $platform, $company, $operator);

    $this->travel(59)->minutes();
    $this->get(route('dashboard'))->assertOk();
    expect(auth()->id())->toBe($operator->id);

    $this->travel(2)->minutes();
    $this->get(route('dashboard'))->assertRedirect(route('admin.companies.edit', $company))->assertSessionHas('error');

    expect(auth()->id())->toBe($platform->id)->and(Impersonation::state())->toBeNull();
    $log = AuditLog::where('action', 'support.impersonation.ended')->firstOrFail();
    expect($log->meta['reason'])->toBe('expired')->and($log->user_id)->toBe($platform->id);

    $this->get(route('dashboard'))->assertNotFound(); // de volta à área da plataforma
    $this->get(route('admin.companies.edit', $company))->assertOk();
});

it('ends the access restoring the platform admin with a regenerated session', function () {
    [$platform, $company, , $operator] = supportWorld();
    startSupport($this, $platform, $company, $operator);
    $during = session()->getId();

    $this->post(route('support.impersonation.end'))->assertRedirect(route('admin.companies.edit', $company))->assertSessionHas('status');

    expect(auth()->id())->toBe($platform->id)->and(session()->getId())->not->toBe($during)->and(Impersonation::state())->toBeNull();
    $log = AuditLog::where('action', 'support.impersonation.ended')->firstOrFail();
    expect($log->meta['reason'])->toBe('manual')->and($log->user_id)->toBe($platform->id)->and($log->subject_id)->toBe($operator->id)->and($log->ip)->not->toBeNull();

    $this->get(route('admin.companies.users.index', $company))->assertOk()->assertDontSee('Sair do acesso');
    $this->post(route('support.impersonation.end'))->assertNotFound(); // sem acesso em andamento
});

it('ends the support access when the accessed user stops being able to sign in', function () {
    [$platform, $company, , $operator] = supportWorld();
    startSupport($this, $platform, $company, $operator);

    $operator->forceFill(['active' => false])->save();
    auth()->forgetGuards(); // a próxima requisição relê o usuário do banco

    $this->get(route('dashboard'))->assertRedirect(route('admin.companies.edit', $company));
    expect(auth()->id())->toBe($platform->id);
    expect(AuditLog::where('action', 'support.impersonation.ended')->first()->meta['reason'])->toBe('target_inactive');
});

it('refuses to access an inactive user, a suspended company, a platform admin or nested accesses', function () {
    [$platform, $company, $admin, $operator, $other] = supportWorld();

    $inactive = memberFor($company, 'operator', ['active' => false]);
    startSupport($this, $platform, $company, $inactive)->assertRedirect()->assertSessionHas('error');
    expect(auth()->id())->toBe($platform->id)->and(Impersonation::state())->toBeNull();

    // Admin da plataforma não está em nenhuma empresa: a URL nunca o resolve (404).
    $this->actingAs($platform)->post(route('support.impersonation.start', [$company, $platform]))->assertNotFound();
    $this->actingAs($platform)->post(route('support.impersonation.start', [$company, $other]))->assertNotFound();

    $company->forceFill(['status' => CompanyStatus::Suspended])->save();
    startSupport($this, $platform, $company, $operator)->assertRedirect()->assertSessionHas('error');
    expect(auth()->id())->toBe($platform->id)->and(Impersonation::state())->toBeNull();
    $company->forceFill(['status' => CompanyStatus::Active])->save();

    // Sem encadear: já em acesso, outro início é 403 e a sessão continua a mesma.
    startSupport($this, $platform, $company, $operator)->assertRedirect(route('dashboard'));
    $this->post(route('support.impersonation.start', [$company, $admin]))->assertForbidden();
    expect(auth()->id())->toBe($operator->id)->and(Impersonation::state()['admin_id'])->toBe($platform->id);
    expect(AuditLog::where('action', 'support.impersonation.started')->count())->toBe(1);

    // O serviço também recusa o encadeamento por conta própria.
    expect(app(Impersonation::class)->refusal(request(), $platform, $admin, $company))->toBe('support.errors.nested');
});

it('writes meta.impersonated_by on audited actions during the access, and never outside it', function () {
    [$platform, $company, $admin] = supportWorld();
    $body = fn (string $name) => ['name' => $name];

    $this->actingAs($admin)->post(route('public-bodies.store'), $body('Órgão Normal'))->assertRedirect();
    $plain = AuditLog::where('action', 'like', 'public_bodies.%')->latest('id')->firstOrFail();
    expect($plain->meta ?? [])->not->toHaveKey('impersonated_by');

    startSupport($this, $platform, $company, $admin);
    $this->post(route('public-bodies.store'), $body('Órgão Suporte'))->assertRedirect();

    $log = AuditLog::where('action', 'like', 'public_bodies.%')->latest('id')->firstOrFail();
    expect($log->id)->not->toBe($plain->id)->and($log->user_id)->toBe($admin->id)->and($log->meta['impersonated_by'])->toBe($platform->id);

    // Depois de sair, volta ao normal.
    $this->post(route('support.impersonation.end'));
    $this->actingAs($admin)->post(route('public-bodies.store'), $body('Órgão Depois', '333333'))->assertRedirect();
    expect(AuditLog::where('action', 'like', 'public_bodies.%')->latest('id')->first()->meta ?? [])->not->toHaveKey('impersonated_by');
});

it('takes the platform admin identity only from the server session, never from the request', function () {
    [$platform, $company, , $operator] = supportWorld();
    $stranger = platformAdmin();

    $this->actingAs($operator)->withHeaders(['X-Impersonated-By' => $platform->id])
        ->get(route('dashboard', ['impersonated_by' => $platform->id, 'admin_id' => $platform->id]))->assertOk();
    expect(Impersonation::state())->toBeNull();

    // Uma sessão com estado de outro usuário é ignorada e descartada.
    $this->actingAs($operator)->withSession([Impersonation::KEY => ['admin_id' => $stranger->id, 'user_id' => 999999, 'company_id' => $company->id, 'started_at' => now()->getTimestamp()]])
        ->get(route('dashboard'))->assertOk();
    expect(Impersonation::state())->toBeNull();
    $this->get(route('admin.dashboard'))->assertNotFound();
});

it('starts and ends only by POST and protects both with CSRF', function () {
    [$platform, $company, , $operator] = supportWorld();

    $this->actingAs($platform)->get(route('support.impersonation.start', [$company, $operator]))->assertStatus(405);
    $this->actingAs($platform)->get(route('support.impersonation.end'))->assertStatus(405);
    $this->actingAs($platform)->put(route('support.impersonation.start', [$company, $operator]))->assertStatus(405);

    // Os formulários levam o token; sem ele (CSRF ligado), 419 e nenhum acesso é aberto.
    $html = $this->actingAs($platform)->get(route('admin.companies.users.index', $company))->getContent();
    expect($html)->toMatch('#action="'.preg_quote(route('support.impersonation.start', [$company, $operator]), '#').'"[^>]*>\s*<input type="hidden" name="_token"#');

    $this->app['env'] = 'local'; // o CSRF fica desligado só quando o ambiente é "testing"
    $this->post(route('support.impersonation.start', [$company, $operator]))->assertStatus(419);
    expect(Impersonation::state())->toBeNull();

    $this->app['env'] = 'testing';
    startSupport($this, $platform, $company, $operator);
    $this->app['env'] = 'local';
    $this->post(route('support.impersonation.end'))->assertStatus(419);
    expect(Impersonation::state())->not->toBeNull()->and(auth()->id())->toBe($operator->id);
    $this->app['env'] = 'testing';

});

it('denies by default: unnamed routes and new settings/account routes answer 403 during the access', function () {
    [$platform, $company, $admin] = supportWorld();
    Route::middleware('web')->get('/_test/settings-novo', fn () => 'x')->name('settings.novo');
    Route::middleware('web')->get('/_test/account-novo', fn () => 'x')->name('account.novo');
    Route::middleware('web')->get('/_test/sem-nome', fn () => 'x');
    Route::middleware('web')->get('/_test/modulo', fn () => 'x')->name('tenders.novo');

    $this->actingAs($admin)->get('/_test/settings-novo')->assertOk();
    startSupport($this, $platform, $company, $admin);

    foreach (['/_test/settings-novo', '/_test/account-novo', '/_test/sem-nome'] as $uri) {
        $this->get($uri)->assertForbidden();
    }
    $this->get('/_test/modulo')->assertOk();
});

it('classifies every registered route as allowed or denied during the support access', function () {
    $allowed = [];
    $denied = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = $route->getName();

        if (str_starts_with($route->uri(), '_test')) {
            continue;
        }

        $isAllowed = $name !== null && Str::is(EnforceImpersonation::ALLOWED, $name);
        $isDenied = $name === null || Str::is(['settings.*', 'account.*', 'password.*', 'admin.*', 'support.impersonation.start', 'support-tickets.*', 'public-notices.items.request', 'public-notices.favorite', 'public-notices.unfavorite', 'public-notices.items.delay', 'public-notices.items.compare', 'public-notices.items.update', 'notifications.mark', 'login', 'two-factor.*', 'legal.accept', 'legal.accept.store', 'digest.*', 'mcp', 'oauth.*', 'widgets.store', 'widgets.update', 'widgets.destroy', 'widgets.reorder', 'widgets.template', 'widgets.reset', 'widgets.restore'], $name);

        // Rota nova precisa cair numa das duas listas: ou entra em EnforceImpersonation::ALLOWED, ou é negada de propósito.
        expect($isAllowed xor $isDenied)->toBeTrue('Rota não classificada para o acesso de suporte: '.($name ?? $route->uri()));
        $isAllowed ? $allowed[] = $name : $denied[] = $name;
    }

    expect($allowed)->toContain('dashboard', 'tenders.index', 'documents.download', 'logout', 'support.impersonation.end')
        ->and($denied)->toContain('settings.company.edit', 'password.change', 'admin.dashboard');
});

it('ends the support access on logout, audits it and keeps the remember token of the user', function () {
    [$platform, $company, , $operator] = supportWorld();
    $operator->forceFill(['remember_token' => 'token-do-dono-123'])->save();
    startSupport($this, $platform, $company, $operator);

    $this->post(route('logout'))->assertRedirect(route('login'));

    expect(auth()->check())->toBeFalse()->and(Impersonation::state())->toBeNull()
        ->and($operator->fresh()->remember_token)->toBe('token-do-dono-123');
    $log = AuditLog::where('action', 'support.impersonation.ended')->firstOrFail();
    expect($log->meta['reason'])->toBe('logout')->and($log->user_id)->toBe($platform->id);
    expect(AuditLog::where('action', 'auth.logout')->exists())->toBeFalse();
});

it('answers JSON 401 on expiry for XHR requests and keeps the redirect for navigation', function () {
    [$platform, $company, , $operator] = supportWorld();
    startSupport($this, $platform, $company, $operator);
    $this->travel(61)->minutes();

    $this->getJson(route('dashboard'))->assertStatus(401)->assertJsonPath('code', 'support_expired');
    expect(auth()->id())->toBe($platform->id)->and(Impersonation::state())->toBeNull();
    expect(AuditLog::where('action', 'support.impersonation.ended')->count())->toBe(1);
});

it('audits document downloads during the access, but not ordinary reads', function () {
    [$platform, $company, $admin] = supportWorld();
    Storage::fake('local');
    $document = Document::factory()->create(['company_id' => $company->id]);
    Storage::disk('local')->put($document->path, '%PDF-1.4 teste');
    startSupport($this, $platform, $company, $admin);

    $this->get(route('documents.index'))->assertOk();
    expect(AuditLog::where('action', 'support.download')->count())->toBe(0);

    $this->get(route('documents.download', $document))->assertOk();
    $log = AuditLog::where('action', 'support.download')->firstOrFail();
    expect($log->subject_id)->toBe($document->id)->and($log->meta['impersonated_by'])->toBe($platform->id)->and($log->meta['route'])->toBe('documents.download');
});

it('restores the previous acting company instead of clearing it', function () {
    [$platform, $companyA] = supportWorld();
    $companyB = Company::factory()->create();
    ActingCompany::set($companyA);

    $request = Request::create('/admin/companies/'.$companyB->uuid.'/users');
    $request->setUserResolver(fn () => $platform);
    $request->setRouteResolver(fn () => (new Illuminate\Routing\Route('GET', '/admin/companies/{company}/users', []))->bind($request));
    $seen = null;

    (new SetActingCompany)->handle($request, function () use (&$seen) {
        $seen = ActingCompany::current()?->getKey();

        return response('ok');
    });

    expect($seen)->toBe($companyB->id)->and(ActingCompany::current()?->getKey())->toBe($companyA->id);
    ActingCompany::set(null);
});

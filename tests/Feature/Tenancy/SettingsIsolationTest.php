<?php

use App\Models\McpToken;
use App\Models\Role;
use App\Models\User;
use App\Services\Mcp\McpTokenService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

/*
| M6b: isolamento A × B em todas as rotas novas de Configurações, e acesso por tipo de usuário.
| Dados da B criados ANTES do actingAs (a trait BelongsToCompany recusa gravar em outra empresa).
*/

beforeEach(function () {
    $this->adminB = companyAdminFor();
    $this->userB = memberFor($this->adminB->company, attributes: ['name' => 'Usuário da B']);
    $this->roleB = Role::factory()->create(['company_id' => $this->adminB->company_id, 'name' => 'Perfil da B']);

    $this->adminA = companyAdminFor();
    $this->userA = memberFor($this->adminA->company);
    $this->roleA = Role::factory()->create(['company_id' => $this->adminA->company_id, 'name' => 'Perfil da A']);

    // A04c: tokens do MCP das duas empresas (rota de revogação com {token}).
    $this->tokenA = app(McpTokenService::class)->issue($this->adminA, 'Token A', CarbonImmutable::now('UTC')->addDay())['token'];
    $this->tokenB = app(McpTokenService::class)->issue($this->adminB, 'Token B', CarbonImmutable::now('UTC')->addDay())['token'];
});

/**
 * @return list<array{0: string, 1: string}> nome e método de cada rota de settings.*
 */
function settingsRoutes(): array
{
    $routes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'settings.')) {
            $routes[] = [$route->getName(), collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first()];
        }
    }

    return $routes;
}

function settingsUrl(string $name, ?Role $role, ?User $user, ?McpToken $token = null): string
{
    return route($name, array_filter(['role' => $role, 'user' => $user, 'token' => $token]));
}

it('answers 404 for every role and user of company B on every settings route', function () {
    $count = 0;

    foreach (settingsRoutes() as [$name, $method]) {
        $needsRole = str_contains($name, 'roles.') && ! in_array($name, ['settings.roles.index', 'settings.roles.create', 'settings.roles.store'], true);
        $needsUser = str_contains($name, 'users.') && ! in_array($name, ['settings.users.index', 'settings.users.create', 'settings.users.store', 'settings.users.credentials'], true);
        $needsToken = str_contains($name, 'mcp.revoke');

        if (! $needsRole && ! $needsUser && ! $needsToken) {
            continue;
        }

        $url = settingsUrl($name, $needsRole ? $this->roleB : null, $needsUser ? $this->userB : null, $needsToken ? $this->tokenB : null);
        $body = ['name' => 'Invadido', 'role' => $this->roleB->uuid, 'active' => 0, 'overrides' => ['quotes' => ['view' => 'deny']], 'matrix' => []];

        $this->actingAs($this->adminA)->call($method, $url, $body)->assertNotFound();
        $this->actingAs($this->adminA)->json($method, $url, $body)->assertNotFound();
        $count++;
    }

    expect($count)->toBe(10);
    expect($this->userB->fresh()->name)->toBe('Usuário da B')->and($this->userB->fresh()->active)->toBeTrue()
        ->and($this->userB->permissionOverrides()->count())->toBe(0)
        ->and(Role::withoutGlobalScopes()->find($this->roleB->id))->not->toBeNull()
        ->and(Role::withoutGlobalScopes()->find($this->roleB->id)->name)->toBe('Perfil da B');
});

it('does not resolve users or roles by numeric id', function () {
    $this->actingAs($this->adminA)->get('/settings/users/'.$this->userA->id)->assertNotFound();
    $this->actingAs($this->adminA)->get('/settings/roles/'.$this->roleA->id)->assertNotFound();
    $this->actingAs($this->adminA)->get(route('settings.users.edit', $this->userA))->assertOk();
});

it('never leaks company B names in the settings screens', function () {
    foreach (['settings.users.index', 'settings.roles.index', 'settings.company.edit', 'settings.users.create', 'settings.roles.create'] as $name) {
        $this->actingAs($this->adminA)->get(route($name))->assertOk()->assertDontSee('Usuário da B')->assertDontSee('Perfil da B')->assertDontSee($this->adminB->company->name);
    }
    $this->actingAs($this->adminA)->get(route('settings.users.index', ['q' => $this->userB->email]))->assertDontSee('Usuário da B')->assertSee('Nenhum usuário encontrado');
});

it('refuses a role of company B in the user form body', function () {
    $this->actingAs($this->adminA)->post(route('settings.users.store'), ['name' => 'Infiltrado', 'email' => 'inf@a.test', 'role' => $this->roleB->uuid])->assertSessionHasErrors('role');
    $this->actingAs($this->adminA)->put(route('settings.users.update', $this->userA), ['name' => 'Infiltrado', 'role' => $this->roleB->uuid])->assertSessionHasErrors('role');

    expect(User::where('email', 'inf@a.test')->exists())->toBeFalse()->and($this->userA->fresh()->role_id)->not->toBe($this->roleB->id);
});

it('answers 403 to non-Admin users on every settings route (own-company records)', function (string $role) {
    $member = memberFor($this->adminA->company, $role);

    foreach (settingsRoutes() as [$name, $method]) {
        $url = settingsUrl($name, str_contains($name, 'roles.') ? $this->roleA : null, str_contains($name, 'users.') ? $this->userA : null, str_contains($name, 'mcp.revoke') ? $this->tokenA : null);

        $this->actingAs($member)->call($method, $url, ['name' => 'x'])->assertForbidden();
        $this->actingAs($member)->json($method, $url, ['name' => 'x'])->assertForbidden();
    }

    $this->actingAs($member)->get('/settings')->assertForbidden();
})->with(['manager', 'operator']);

it('ends the session of a deactivated Admin instead of serving settings', function () {
    $deactivated = companyAdminFor($this->adminA->company);
    $deactivated->forceFill(['active' => false])->saveQuietly();

    $this->actingAs($deactivated)->get(route('settings.users.index'))->assertRedirect(route('login'));
});

it('answers 404 to the platform admin on every company settings route, and to company users on /admin', function () {
    $platform = platformAdmin();

    foreach (settingsRoutes() as [$name, $method]) {
        $url = settingsUrl($name, str_contains($name, 'roles.') ? $this->roleA : null, str_contains($name, 'users.') ? $this->userA : null, str_contains($name, 'mcp.revoke') ? $this->tokenA : null);

        $this->actingAs($platform)->call($method, $url, ['name' => 'x'])->assertNotFound();
    }
    $this->actingAs($platform)->get('/settings')->assertNotFound();

    $company = $this->adminA->company;
    $this->actingAs($this->adminA)->get('/admin')->assertNotFound();
    $this->actingAs($this->adminA)->get(route('admin.companies.create'))->assertNotFound();
    $this->actingAs($this->adminA)->patch(route('admin.companies.status', $company), ['status' => 'suspended'])->assertNotFound();
    expect($company->fresh()->isActive())->toBeTrue();
});

it('requires login for every settings and admin route', function () {
    foreach (settingsRoutes() as [$name, $method]) {
        $url = settingsUrl($name, str_contains($name, 'roles.') ? $this->roleA : null, str_contains($name, 'users.') ? $this->userA : null, str_contains($name, 'mcp.revoke') ? $this->tokenA : null);

        $this->call($method, $url)->assertRedirect(route('login'));
    }
    $this->get('/admin')->assertRedirect(route('login'));
    $this->get(route('password.change'))->assertRedirect(route('login'));
});

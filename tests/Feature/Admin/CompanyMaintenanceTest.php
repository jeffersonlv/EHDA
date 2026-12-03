<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Role;
use App\Models\User;
use App\Support\ActingCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| ADR-0016, item 1: o admin da plataforma mantém usuários, perfis e ajustes individuais da empresa da URL,
| com os mesmos serviços do Admin da empresa e auditoria meta.via = "platform".
*/

function platformWorld(): array
{
    $companyA = Company::factory()->create(['name' => 'Empresa Alfa']);
    $companyB = Company::factory()->create(['name' => 'Empresa Beta']);
    $adminA = companyAdminFor($companyA, ['name' => 'Admin Alfa']);
    $memberA = memberFor($companyA, 'operator', ['name' => 'Operador Alfa']);
    $adminB = companyAdminFor($companyB, ['name' => 'Admin Beta']);
    $memberB = memberFor($companyB, 'operator', ['name' => 'Operador Beta']);

    return [platformAdmin(), $companyA, $companyB, $adminA, $memberA, $adminB, $memberB];
}

it('answers 404 to company users and guests redirect on every maintenance and support route', function () {
    [, $companyA, , $adminA, $memberA] = platformWorld();

    $urls = [
        ['get', route('admin.companies.users.index', $companyA)],
        ['get', route('admin.companies.users.create', $companyA)],
        ['get', route('admin.companies.users.edit', [$companyA, $memberA])],
        ['get', route('admin.companies.users.permissions.edit', [$companyA, $memberA])],
        ['get', route('admin.companies.roles.index', $companyA)],
        ['get', route('admin.companies.roles.create', $companyA)],
        ['post', route('admin.companies.users.reset-password', [$companyA, $memberA])],
        ['post', route('support.impersonation.start', [$companyA, $memberA])],
        ['post', route('support.impersonation.end')],
    ];

    foreach ([$adminA, $memberA] as $companyUser) {
        foreach ($urls as [$method, $url]) {
            $this->actingAs($companyUser)->{$method}($url)->assertNotFound();
        }
    }

    auth()->logout();
    foreach ($urls as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }
});

it('lists only the users of the company in the URL, with tabs and the support button', function () {
    [$platform, $companyA, , , $memberA] = platformWorld();

    $page = $this->actingAs($platform)->get(route('admin.companies.users.index', $companyA))->assertOk()
        ->assertSee('Operador Alfa')->assertSee('Admin Alfa')->assertDontSee('Operador Beta')->assertDontSee('Admin Beta');

    expect($page->getContent())->toContain('Acessar como')
        ->and($page->getContent())->toContain(route('support.impersonation.start', [$companyA, $memberA]))
        ->and($page->getContent())->toContain(route('admin.companies.roles.index', $companyA));
    expect(ActingCompany::current())->toBeNull(); // contexto limpo ao fim da requisição
});

it('isolates users and roles of another company with 404 on every action', function () {
    [$platform, $companyA, , , , , $memberB] = platformWorld();
    $roleB = roleOf($memberB->company, 'manager');

    foreach ([
        ['get', route('admin.companies.users.edit', [$companyA, $memberB])],
        ['put', route('admin.companies.users.update', [$companyA, $memberB]), ['name' => 'X', 'role' => roleOf($companyA, 'operator')->uuid]],
        ['patch', route('admin.companies.users.active', [$companyA, $memberB]), ['active' => 0]],
        ['post', route('admin.companies.users.reset-password', [$companyA, $memberB])],
        ['get', route('admin.companies.users.permissions.edit', [$companyA, $memberB])],
        ['put', route('admin.companies.users.permissions.update', [$companyA, $memberB]), ['overrides' => ['suppliers' => ['view' => 'deny']]]],
        ['post', route('support.impersonation.start', [$companyA, $memberB])],
        ['get', route('admin.companies.roles.edit', [$companyA, $roleB])],
        ['put', route('admin.companies.roles.update', [$companyA, $roleB]), ['name' => 'Sequestrado']],
        ['delete', route('admin.companies.roles.destroy', [$companyA, $roleB])],
    ] as $case) {
        [$method, $url, $data] = $case + [2 => []];
        $this->actingAs($platform)->{$method}($url, $data)->assertNotFound();
    }

    expect($memberB->fresh()->active)->toBeTrue()->and($roleB->fresh()->name)->not->toBe('Sequestrado');
    $this->actingAs($platform)->get('/admin/companies/'.fake()->uuid().'/users')->assertNotFound();
});

it('creates a user in the company of the URL, shows the temporary password once and audits via platform', function () {
    [$platform, $companyA, $companyB] = platformWorld();

    $this->actingAs($platform)->post(route('admin.companies.users.store', $companyA), [
        'name' => 'Nova Pessoa', 'email' => 'Nova@Alfa.test', 'role' => roleOf($companyA, 'manager')->uuid,
        'company_id' => $companyB->id, 'is_platform_admin' => 1, 'active' => 0,
    ])->assertRedirect(route('admin.companies.users.credentials', $companyA));

    $user = User::where('email', 'nova@alfa.test')->firstOrFail();
    expect($user->company_id)->toBe($companyA->id)->and($user->isPlatformAdmin())->toBeFalse()->and($user->active)->toBeTrue()->and($user->must_change_password)->toBeTrue();

    $log = AuditLog::where('action', 'users.created')->where('subject_id', $user->id)->firstOrFail();
    expect($log->user_id)->toBe($platform->id)->and($log->company_id)->toBe($companyA->id)->and($log->meta['via'])->toBe('platform');
});

it('shows the temporary password once with no-store and keeps it out of the audit trail', function () {
    [$platform, $companyA, , , $memberA] = platformWorld();
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'sessao-alvo', 'user_id' => $memberA->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);

    $this->actingAs($platform)->post(route('admin.companies.users.reset-password', [$companyA, $memberA]))
        ->assertRedirect(route('admin.companies.users.credentials', $companyA));

    $page = $this->actingAs($platform)->get(route('admin.companies.users.credentials', $companyA))->assertOk();
    $password = (string) str($page->getContent())->after('select-all')->after('>')->before('<')->trim();

    expect($password)->toHaveLength(14)
        ->and($page->headers->get('Cache-Control'))->toContain('no-store')
        ->and(DB::table('sessions')->where('id', 'sessao-alvo')->exists())->toBeFalse()
        ->and(json_encode(AuditLog::all()->toArray()))->not->toContain($password);

    $this->actingAs($platform)->get(route('admin.companies.users.credentials', $companyA))->assertRedirect(route('admin.companies.users.index', $companyA));

    $log = AuditLog::where('action', 'users.password_reset_by_admin')->firstOrFail();
    expect($log->meta['via'])->toBe('platform')->and($log->company_id)->toBe($companyA->id);
});

it('rejects a role of another company when creating or editing users', function () {
    [$platform, $companyA, $companyB, , $memberA] = platformWorld();

    $this->actingAs($platform)->post(route('admin.companies.users.store', $companyA), ['name' => 'X', 'email' => 'x@a.test', 'role' => roleOf($companyB, 'admin')->uuid])->assertSessionHasErrors('role');
    $this->actingAs($platform)->put(route('admin.companies.users.update', [$companyA, $memberA]), ['name' => 'X', 'role' => roleOf($companyB, 'admin')->uuid])->assertSessionHasErrors('role');
    expect(User::where('email', 'x@a.test')->exists())->toBeFalse();
});

it('protects the last active Admin when maintained by the platform', function () {
    [$platform, $companyA, , $adminA] = platformWorld();

    $this->actingAs($platform)->patch(route('admin.companies.users.active', [$companyA, $adminA]), ['active' => 0])->assertSessionHas('error');
    $this->actingAs($platform)->put(route('admin.companies.users.update', [$companyA, $adminA]), ['name' => $adminA->name, 'role' => roleOf($companyA, 'operator')->uuid])->assertSessionHas('error');

    $adminA->refresh();
    expect($adminA->active)->toBeTrue()->and($adminA->role->isSystemAdmin())->toBeTrue();

    // Com um segundo Admin ativo, o primeiro pode sair.
    $second = companyAdminFor($companyA);
    $this->actingAs($platform)->patch(route('admin.companies.users.active', [$companyA, $adminA]), ['active' => 0])->assertSessionHas('status');
    expect($adminA->fresh()->active)->toBeFalse()->and($second->fresh()->active)->toBeTrue();
});

it('maintains roles through the platform with the system Admin role read-only', function () {
    [$platform, $companyA] = platformWorld();

    $this->actingAs($platform)->post(route('admin.companies.roles.store', $companyA), ['name' => 'Financeiro', 'description' => 'Só consulta', 'matrix' => ['suppliers' => ['view']]])->assertRedirect();
    $role = Role::withoutGlobalScope('company')->where('company_id', $companyA->id)->where('name', 'Financeiro')->firstOrFail();

    $this->actingAs($platform)->put(route('admin.companies.roles.update', [$companyA, $role]), ['name' => 'Financeiro 2', 'matrix' => ['suppliers' => ['view', 'update']]])->assertRedirect();
    expect($role->fresh()->name)->toBe('Financeiro 2')->and($role->fresh()->permissionMatrix()['suppliers'])->toContain('update');

    $admin = roleOf($companyA, 'admin');
    $this->actingAs($platform)->get(route('admin.companies.roles.edit', [$companyA, $admin]))->assertOk();
    $this->actingAs($platform)->put(route('admin.companies.roles.update', [$companyA, $admin]), ['name' => 'Hack'])->assertForbidden();
    $this->actingAs($platform)->delete(route('admin.companies.roles.destroy', [$companyA, $admin]))->assertForbidden();

    // Perfil em uso não é excluído; sem uso, sim.
    $this->actingAs($platform)->delete(route('admin.companies.roles.destroy', [$companyA, roleOf($companyA, 'operator')]))->assertSessionHas('error');
    $this->actingAs($platform)->delete(route('admin.companies.roles.destroy', [$companyA, $role]))->assertRedirect(route('admin.companies.roles.index', $companyA));
    expect(Role::withoutGlobalScope('company')->whereKey($role->id)->exists())->toBeFalse();

    foreach (['permissions.role_created', 'permissions.role_updated', 'permissions.role_deleted'] as $action) {
        $log = AuditLog::where('action', $action)->first();
        expect($log?->meta['via'] ?? null)->toBe('platform', $action)->and($log->user_id)->toBe($platform->id);
    }
});

it('edits individual overrides through the platform and audits them', function () {
    [$platform, $companyA, , $adminA, $memberA] = platformWorld();

    $this->actingAs($platform)->get(route('admin.companies.users.permissions.edit', [$companyA, $memberA]))->assertOk()->assertSee('Operador Alfa');
    $this->actingAs($platform)->put(route('admin.companies.users.permissions.update', [$companyA, $memberA]), ['overrides' => ['suppliers' => ['view' => 'deny']]])
        ->assertRedirect(route('admin.companies.users.permissions.edit', [$companyA, $memberA]));

    expect($memberA->permissionOverrides()->count())->toBe(1);
    $log = AuditLog::where('action', 'permissions.override_changed')->firstOrFail();
    expect($log->meta['via'])->toBe('platform')->and($log->company_id)->toBe($companyA->id);

    $this->actingAs($platform)->put(route('admin.companies.users.permissions.update', [$companyA, $adminA]), ['overrides' => ['suppliers' => ['view' => 'deny']]])->assertForbidden();
});

it('does not let the platform admin reach company-area routes or leak the acting company across requests', function () {
    [$platform, $companyA] = platformWorld();

    $this->actingAs($platform)->get(route('admin.companies.users.index', $companyA))->assertOk();
    $this->actingAs($platform)->get(route('settings.users.index'))->assertNotFound();
    $this->actingAs($platform)->get(route('dashboard'))->assertNotFound();
    expect(Role::query()->count())->toBe(0); // fora da manutenção, o admin da plataforma continua sem enxergar dados de empresa
});

it('only knows the role routes as admin routes bound to a company model (the M01 sweep exception is exact)', function () {
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'admin.')) {
            continue;
        }

        foreach ($route->signatureParameters(['subClass' => Model::class]) as $parameter) {
            $class = $parameter->getType()?->getName();

            if ($class !== null && in_array(BelongsToCompany::class, class_uses_recursive($class), true)) {
                expect($route->getName())->toStartWith('admin.companies.roles.');
            }
        }
    }
});

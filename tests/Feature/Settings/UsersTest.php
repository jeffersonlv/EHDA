<?php

use App\Exceptions\LastAdminException;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Permissions\PermissionManager;
use Illuminate\Support\Facades\DB;

/*
| M6b, 5.2: usuários da empresa, ativar/desativar, perfil, último Admin.
*/

it('creates a user in the company of the admin and ignores forged body fields', function () {
    $admin = companyAdminFor();
    $other = companyAdminFor();

    $this->actingAs($admin)->post(route('settings.users.store'), [
        'name' => 'Ana Lima', 'email' => 'ANA@Empresa-A.test', 'role' => roleOf($admin->company, 'manager')->uuid,
        'company_id' => $other->company_id, 'is_platform_admin' => 1, 'active' => 0, 'must_change_password' => 0, 'password' => 'Forjada-123!x', 'role_id' => 1,
    ])->assertRedirect(route('settings.users.credentials'));

    $user = User::where('email', 'ana@empresa-a.test')->firstOrFail();

    expect($user->company_id)->toBe($admin->company_id)
        ->and($user->isPlatformAdmin())->toBeFalse()
        ->and($user->active)->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->role->name)->toBe('Gestor')
        ->and(Hash::check('Forjada-123!x', $user->password))->toBeFalse();
});

it('validates user creation (duplicated e-mail, missing or foreign role)', function () {
    $admin = companyAdminFor();
    $other = companyAdminFor();
    $existing = memberFor($admin->company);

    $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'X', 'email' => strtoupper($existing->email), 'role' => roleOf($admin->company, 'operator')->uuid])->assertSessionHasErrors('email');
    $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'X', 'email' => $other->email, 'role' => roleOf($admin->company, 'operator')->uuid])->assertSessionHasErrors('email');
    $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'X', 'email' => 'x@a.test'])->assertSessionHasErrors('role');
    $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'X', 'email' => 'x@a.test', 'role' => roleOf($other->company, 'admin')->uuid])->assertSessionHasErrors('role');
    $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'X', 'email' => 'x@a.test', 'role' => 'não-é-uuid'])->assertSessionHasErrors('role');

    expect(User::where('email', 'x@a.test')->exists())->toBeFalse();
});

it('edits name and role, never the e-mail, and audits it', function () {
    $admin = companyAdminFor();
    $user = memberFor($admin->company, attributes: ['name' => 'Antigo']);
    $email = $user->email;

    $this->actingAs($admin)->put(route('settings.users.update', $user), ['name' => 'Novo Nome', 'email' => 'trocado@x.test', 'role' => roleOf($admin->company, 'manager')->uuid, 'company_id' => 77])
        ->assertRedirect(route('settings.users.index'));

    $user->refresh();
    expect($user->name)->toBe('Novo Nome')->and($user->email)->toBe($email)->and($user->role->name)->toBe('Gestor')->and($user->company_id)->toBe($admin->company_id)
        ->and(AuditLog::where('action', 'users.updated')->where('company_id', $admin->company_id)->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'permissions.user_role_changed')->where('company_id', $admin->company_id)->exists())->toBeTrue();
});

it('deactivates a user: open sessions end and login is refused; reactivating restores it', function () {
    config(['session.driver' => 'database']);
    $admin = companyAdminFor();
    $user = memberFor($admin->company);
    DB::table('sessions')->insert(['id' => 'sessao-usuario', 'user_id' => $user->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'x', 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);

    $this->actingAs($admin)->patch(route('settings.users.active', $user), ['active' => 0])->assertSessionHas('status');
    expect($user->fresh()->active)->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'sessao-usuario')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'users.deactivated')->where('company_id', $admin->company_id)->exists())->toBeTrue();

    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'Password!123'])->assertSessionHasErrors('email');
    $this->assertGuest();

    // Sessão aberta no mesmo processo também cai na próxima requisição (EnsureUserIsActive).
    $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('login'));

    $this->actingAs($admin)->patch(route('settings.users.active', $user), ['active' => 1])->assertSessionHas('status');
    expect($user->fresh()->active)->toBeTrue();
    auth()->logout();
    $this->post('/login', ['email' => $user->email, 'password' => 'Password!123'])->assertRedirect();
});

it('refuses to deactivate yourself', function () {
    $admin = companyAdminFor();
    companyAdminFor($admin->company);

    $this->actingAs($admin)->patch(route('settings.users.active', $admin), ['active' => 0])->assertSessionHas('error');
    expect($admin->fresh()->active)->toBeTrue();
});

it('protects the last active Admin: deactivate, demote and move all fail with a friendly error', function () {
    $admin = companyAdminFor();
    $operatorRole = roleOf($admin->company, 'operator');
    // O Admin é o único ativo; outro Admin inativo não conta.
    $inactiveAdmin = companyAdminFor($admin->company, ['active' => false]);
    $second = memberFor($admin->company);

    // Desativar o último Admin (feito por outro Admin precisaria existir; aqui um Operador forçando o serviço via Admin único = ele mesmo é bloqueado antes).
    $this->actingAs($admin)->put(route('settings.users.update', $admin), ['name' => $admin->name, 'role' => $operatorRole->uuid])
        ->assertSessionHas('error', 'Você não pode trocar o seu próprio perfil. Peça a outro Admin.')->assertStatus(302);
    expect($admin->fresh()->role->isSystemAdmin())->toBeTrue();

    // Pelo serviço (como o Admin de outro caminho): desativar e rebaixar o único Admin.
    expect(fn () => app(PermissionManager::class)->setActive(User::find($admin->id), false))->toThrow(LastAdminException::class);
    expect(fn () => app(PermissionManager::class)->assignRole(User::find($admin->id), $operatorRole))->toThrow(LastAdminException::class);

    // Com dois Admins ativos, um sai sem erro.
    $this->actingAs($admin)->put(route('settings.users.update', $second), ['name' => $second->name, 'role' => roleOf($admin->company, 'admin')->uuid])->assertSessionHasNoErrors();
    $this->actingAs($admin)->patch(route('settings.users.active', $second), ['active' => 0])->assertSessionHas('status');
    expect($second->fresh()->active)->toBeFalse();

    // ... e agora o Admin restante volta a ser o único: desativar o "segundo" já inativo não muda isso; reativar e rebaixar funciona.
    $this->actingAs($admin)->patch(route('settings.users.active', $second), ['active' => 1])->assertSessionHas('status');
    $this->actingAs($second->fresh())->put(route('settings.users.update', $admin), ['name' => $admin->name, 'role' => $operatorRole->uuid])->assertSessionHasNoErrors();
    expect($admin->fresh()->role->name)->toBe('Operador');

    // O último Admin restante ($second) não pode ser desativado nem pelo outro caminho.
    $this->actingAs($second->fresh())->patch(route('settings.users.active', $second), ['active' => 0])->assertSessionHas('error');
    expect($second->fresh()->active)->toBeTrue();
});

it('shows the last Admin note and disables deactivation in the list', function () {
    $admin = companyAdminFor();
    $member = memberFor($admin->company);

    $html = $this->actingAs($admin)->get(route('settings.users.index'))->assertOk()->getContent();
    expect($html)->toContain('é o único Admin ativo')
        ->and($html)->not->toContain(route('settings.users.active', $admin))
        ->and($html)->toContain(route('settings.users.active', $member));
});

it('lists, searches and filters users of the company only', function () {
    $admin = companyAdminFor();
    $maria = memberFor($admin->company, attributes: ['name' => 'Maria Teste', 'email' => 'maria@a.test']);
    memberFor($admin->company, attributes: ['name' => 'João Inativo', 'active' => false]);
    $outsider = companyAdminFor(attributes: ['name' => 'Fulano de Outra Empresa']);

    $this->actingAs($admin)->get(route('settings.users.index'))->assertOk()->assertSee('Maria Teste')->assertSee('João Inativo')->assertDontSee('Fulano de Outra Empresa');
    $this->actingAs($admin)->get(route('settings.users.index', ['q' => 'maria@']))->assertSee('Maria Teste')->assertDontSee('João Inativo');
    $this->actingAs($admin)->get(route('settings.users.index', ['status' => 'inactive']))->assertSee('João Inativo')->assertDontSee('Maria Teste');
    $this->actingAs($admin)->get(route('settings.users.index', ['q' => $outsider->email]))->assertDontSee('Fulano de Outra Empresa');
});

<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Permissions\PermissionManager;

/*
| M6b, 5.1: perfis da empresa e matriz módulos × 5 ações (ADR-0012).
*/

it('creates a role with the matrix and turns "Ver" on automatically', function () {
    $admin = companyAdminFor();

    $this->actingAs($admin)->post(route('settings.roles.store'), [
        'name' => 'Compras', 'description' => 'Time de compras',
        'matrix' => ['quotes' => ['view', 'create'], 'suppliers' => ['view'], 'products' => ['update']],
        // Tentativas de forjar a empresa ou o tipo do perfil são ignoradas.
        'company_id' => 999, 'is_system_admin' => 1, 'system_key' => 'admin',
    ])->assertRedirect();

    $role = Role::where('name', 'Compras')->firstOrFail();
    $role->load('permissions');

    expect($role->company_id)->toBe($admin->company_id)
        ->and($role->isSystemAdmin())->toBeFalse()
        ->and($role->system_key)->toBeNull()
        ->and($role->permissionMatrix())->toBe(['suppliers' => ['view'], 'products' => ['view', 'update'], 'quotes' => ['view', 'create']])
        ->and(AuditLog::where('action', 'permissions.role_created')->where('company_id', $admin->company_id)->exists())->toBeTrue();
});

it('rejects duplicated names (any case) and invalid matrices', function () {
    $admin = companyAdminFor();
    $other = companyAdminFor();
    Role::factory()->create(['company_id' => $admin->company_id, 'name' => 'Compras']);

    $this->actingAs($admin)->post(route('settings.roles.store'), ['name' => 'compras'])->assertSessionHasErrors('name');
    $this->actingAs($admin)->post(route('settings.roles.store'), ['name' => 'Outro', 'matrix' => ['financials' => ['create']]])->assertSessionHasErrors('matrix');
    $this->actingAs($admin)->post(route('settings.roles.store'), ['name' => 'Outro', 'matrix' => ['inexistente' => ['view']]])->assertSessionHasErrors('matrix');
    $this->actingAs($admin)->post(route('settings.roles.store'), ['name' => 'Outro', 'matrix' => ['quotes' => ['hack']]])->assertSessionHasErrors('matrix');
    $this->actingAs($admin)->post(route('settings.roles.store'), ['name' => ''])->assertSessionHasErrors('name');

    expect(Role::where('name', 'Outro')->exists())->toBeFalse();

    // O mesmo nome em outra empresa é permitido.
    $this->actingAs($other)->post(route('settings.roles.store'), ['name' => 'Compras'])->assertSessionHasNoErrors();
});

it('updates a role keeping a name unique, and audits before and after', function () {
    $admin = companyAdminFor();
    $role = Role::factory()->create(['company_id' => $admin->company_id, 'name' => 'Compras']);
    app(PermissionManager::class)->syncRolePermissions($role, ['quotes' => ['view']]);

    $this->actingAs($admin)->put(route('settings.roles.update', $role), ['name' => 'Compras', 'description' => 'novo', 'matrix' => ['quotes' => ['view', 'delete'], 'documents' => ['view']]])
        ->assertRedirect(route('settings.roles.edit', $role));

    $role->refresh()->load('permissions');
    $audit = AuditLog::where('action', 'permissions.role_updated')->latest('id')->firstOrFail();

    expect($role->description)->toBe('novo')
        ->and($role->permissionMatrix())->toBe(['quotes' => ['view', 'delete'], 'documents' => ['view']])
        ->and($audit->meta['before'])->toBe(['quotes' => ['view']])
        ->and($audit->meta['after'])->toBe(['quotes' => ['view', 'delete'], 'documents' => ['view']])
        ->and($audit->company_id)->toBe($admin->company_id);

    // Desmarcar "Ver" com outra ação marcada é ignorado no servidor.
    $this->actingAs($admin)->put(route('settings.roles.update', $role), ['name' => 'Compras', 'matrix' => ['quotes' => ['create']]]);
    expect($role->fresh()->load('permissions')->permissionMatrix())->toBe(['quotes' => ['view', 'create']]);
});

it('shows the system Admin role read-only and refuses to change or delete it', function () {
    $admin = companyAdminFor();
    $adminRole = roleOf($admin->company, 'admin');

    $this->actingAs($admin)->get(route('settings.roles.edit', $adminRole))->assertOk()->assertSee('Acesso total, não pode ser editado.');
    $this->actingAs($admin)->put(route('settings.roles.update', $adminRole), ['name' => 'Hackeado', 'matrix' => []])->assertForbidden();
    $this->actingAs($admin)->delete(route('settings.roles.destroy', $adminRole))->assertForbidden();

    expect($adminRole->fresh()->name)->toBe('Admin');
});

it('blocks deleting a role with users (with the count) and deletes an empty one', function () {
    $admin = companyAdminFor();
    $role = Role::factory()->create(['company_id' => $admin->company_id, 'name' => 'Compras']);
    User::factory()->withRole($role)->count(3)->create();

    $this->actingAs($admin)->delete(route('settings.roles.destroy', $role))
        ->assertSessionHas('error', 'Há 3 usuários neste perfil. Troque o perfil deles antes.');
    expect(Role::find($role->id))->not->toBeNull()
        ->and(AuditLog::where('action', 'roles.delete_blocked')->where('company_id', $admin->company_id)->exists())->toBeTrue();

    $empty = Role::factory()->create(['company_id' => $admin->company_id, 'name' => 'Vazio']);
    $this->actingAs($admin)->delete(route('settings.roles.destroy', $empty))->assertRedirect(route('settings.roles.index'));
    expect(Role::find($empty->id))->toBeNull()
        ->and(AuditLog::where('action', 'permissions.role_deleted')->exists())->toBeTrue();

    // Gestor e Operador padrão são editáveis e excluíveis se vazios.
    $manager = roleOf($admin->company, 'manager');
    $this->actingAs($admin)->delete(route('settings.roles.destroy', $manager))->assertRedirect(route('settings.roles.index'));
});

it('lists roles with the user counts and the system badge', function () {
    $admin = companyAdminFor();

    $this->actingAs($admin)->get(route('settings.roles.index'))->assertOk()->assertSee('Sistema')->assertSee('Gestor')->assertSee('Operador');
    $this->actingAs($admin)->get(route('settings.roles.create'))->assertOk()->assertSee('Marcar tudo')->assertSee('Não se aplica');
});

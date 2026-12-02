<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\AuditLog;
use App\Models\Company;
use App\Services\Permissions\PermissionManager;
use App\Services\Permissions\PermissionResolver;

/*
| M6b, 5.2: ajustes individuais Herdar/Permitir/Negar; o efeito exibido vem do PermissionResolver.
*/

it('allows over a role without access, denies over a role with access, and inherit removes the row', function () {
    $admin = companyAdminFor();
    $target = userWithPermissions($admin->company, ['quotes' => ['view']]);

    $this->actingAs($admin)->put(route('settings.users.permissions.update', $target), ['overrides' => [
        'suppliers' => ['view' => 'allow', 'update' => 'allow'],
        'quotes' => ['view' => 'deny'],
        'documents' => ['view' => 'inherit'],
    ]])->assertRedirect(route('settings.users.permissions.edit', $target));

    $resolver = app(PermissionResolver::class);
    $resolver->forget();
    $fresh = $target->fresh();

    expect($resolver->allows($fresh, Module::Suppliers, PermissionAction::Update))->toBeTrue()
        ->and($resolver->allows($fresh, Module::Suppliers, PermissionAction::View))->toBeTrue()
        ->and($resolver->allows($fresh, Module::Quotes, PermissionAction::View))->toBeFalse()
        ->and($fresh->permissionOverrides()->count())->toBe(3);

    // Herdar remove a linha; só diferenças geram auditoria.
    $before = AuditLog::where('action', 'permissions.override_changed')->count();
    $this->actingAs($admin)->put(route('settings.users.permissions.update', $target), ['overrides' => [
        'suppliers' => ['view' => 'allow', 'update' => 'inherit'],
        'quotes' => ['view' => 'deny'],
    ]]);

    $log = AuditLog::where('action', 'permissions.override_changed')->latest('id')->first();
    expect($target->fresh()->permissionOverrides()->count())->toBe(2)
        ->and(AuditLog::where('action', 'permissions.override_changed')->count())->toBe($before + 1)
        ->and($log->meta)->toMatchArray(['module' => 'suppliers', 'action' => 'update', 'before' => 'allow', 'after' => 'inherit'])
        ->and($log->company_id)->toBe($admin->company_id);
});

it('shows the effect computed by the PermissionResolver', function () {
    $admin = companyAdminFor();
    $target = userWithPermissions($admin->company, ['quotes' => ['create']]);
    app(PermissionManager::class)->setOverride($target, Module::Suppliers, PermissionAction::Delete, PermissionEffect::Allow);
    app(PermissionManager::class)->setOverride($target, Module::Documents, PermissionAction::View, PermissionEffect::Deny);

    $html = $this->actingAs($admin)->get(route('settings.users.permissions.edit', $target))->assertOk()->getContent();

    expect($html)->toContain('Permitido · automático')   // Ver em Orçamentos ligado por Criar
        ->and($html)->toContain('Permitido · perfil')     // Criar em Orçamentos
        ->and($html)->toContain('Permitido · individual') // Excluir em Fornecedores
        ->and($html)->toContain('Negado · individual')    // Ver em Documentações
        ->and($html)->toContain('Negado · perfil')
        ->and($html)->toContain('2 ajustes');
});

it('takes effect on the very next request of the target user', function () {
    $admin = companyAdminFor();
    $target = userWithPermissions($admin->company, ['quotes' => ['view']]);

    $this->actingAs($target)->get('/suppliers')->assertForbidden();
    $this->actingAs($admin)->put(route('settings.users.permissions.update', $target), ['overrides' => ['suppliers' => ['view' => 'allow']]]);
    $this->actingAs($target->fresh())->get('/suppliers')->assertOk();
});

it('ignores overrides for the system Admin (read-only screen, 403 on save)', function () {
    $admin = companyAdminFor();
    $otherAdmin = companyAdminFor($admin->company);

    $this->actingAs($admin)->get(route('settings.users.permissions.edit', $otherAdmin))->assertOk()->assertSee('O Admin do sistema tem acesso total e ignora ajustes individuais.');
    $this->actingAs($admin)->put(route('settings.users.permissions.update', $otherAdmin), ['overrides' => ['quotes' => ['view' => 'deny']]])->assertForbidden();
    expect($otherAdmin->permissionOverrides()->count())->toBe(0);
});

it('rejects invalid modules, actions and values with 422', function (array $overrides) {
    $admin = companyAdminFor();
    $target = memberFor($admin->company);

    $this->actingAs($admin)->put(route('settings.users.permissions.update', $target), ['overrides' => $overrides])->assertSessionHasErrors();
    expect($target->permissionOverrides()->count())->toBe(0);

    $this->actingAs($admin)->putJson(route('settings.users.permissions.update', $target), ['overrides' => $overrides])->assertStatus(422);
})->with([
    'unknown module' => [['nope' => ['view' => 'allow']]],
    'unsupported action' => [['financials' => ['create' => 'allow']]],
    'unknown action' => [['quotes' => ['fly' => 'allow']]],
    'unknown value' => [['quotes' => ['view' => 'maybe']]],
]);

it('keeps the override screen free of other company data and forged fields', function () {
    $admin = companyAdminFor();
    $target = memberFor($admin->company);
    $foreign = Company::factory()->create();

    $this->actingAs($admin)->put(route('settings.users.permissions.update', $target), ['company_id' => $foreign->id, 'user_id' => 1, 'overrides' => ['quotes' => ['view' => 'allow']]])->assertSessionHasNoErrors();

    expect($target->permissionOverrides()->first()->user_id)->toBe($target->id);
});

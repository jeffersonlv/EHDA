<?php

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Models\AuditLog;
use App\Models\Company;
use App\Services\Permissions\PermissionManager;

beforeEach(function () {
    $this->company = Company::factory()->create();
    $this->admin = companyAdminFor($this->company);
    $this->manager = app(PermissionManager::class);
    $this->actingAs($this->admin);
});

it('audits role permission changes with who, when and before/after', function () {
    $role = roleOf($this->company, 'operator');

    $this->manager->syncRolePermissions($role, ['tenders' => ['view', 'delete']]);

    $log = AuditLog::where('action', 'permissions.role_updated')->firstOrFail();

    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->company_id)->toBe($this->company->id)
        ->and($log->created_at)->not->toBeNull()
        ->and($log->subject_id)->toBe($role->id)
        ->and($log->meta['before']['tenders'])->toBe(['view', 'create', 'update'])
        ->and($log->meta['after'])->toBe(['tenders' => ['view', 'delete']]);
});

it('audits individual overrides', function () {
    $user = memberFor($this->company);

    $this->manager->setOverride($user, Module::Quotes, PermissionAction::Export, PermissionEffect::Allow);
    $this->manager->setOverride($user, Module::Quotes, PermissionAction::Export, PermissionEffect::Deny);
    $this->manager->setOverride($user, Module::Quotes, PermissionAction::Export, null);

    $logs = AuditLog::where('action', 'permissions.override_changed')->orderBy('id')->get();

    expect($logs->map(fn ($l) => [$l->meta['before'], $l->meta['after']])->all())
        ->toBe([['inherit', 'allow'], ['allow', 'deny'], ['deny', 'inherit']])
        ->and($logs->first()->meta['module'])->toBe('quotes')
        ->and($logs->first()->user_id)->toBe($this->admin->id);
});

it('audits role assignment, activation and role lifecycle', function () {
    $user = memberFor($this->company);

    $this->manager->assignRole($user, roleOf($this->company, 'manager'));
    $this->manager->setActive($user, false);
    $role = $this->manager->createRole($this->company, 'Comprador');
    $this->manager->updateRole($role, 'Compras');
    $this->manager->deleteRole($role);

    $assign = AuditLog::where('action', 'permissions.user_role_changed')->firstOrFail();

    expect($assign->meta)->toBe(['before' => 'Operador', 'after' => 'Gestor'])
        ->and(AuditLog::where('action', 'users.deactivated')->exists())->toBeTrue()
        ->and(AuditLog::whereIn('action', ['permissions.role_created', 'permissions.role_renamed', 'permissions.role_deleted'])->count())->toBe(3);
});

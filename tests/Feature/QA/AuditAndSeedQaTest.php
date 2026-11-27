<?php

use App\Enums\Module;
use App\Enums\PermissionAction as A;
use App\Enums\PermissionEffect;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\Permissions\PermissionManager;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/*
| QA (M0): auditoria sem dados sensíveis em todos os fluxos; seeds idempotentes.
*/

it('never stores passwords, tokens or e-mails in clear in audit_logs across the M0 flows', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);
    $user = memberFor($company, 'operator', ['email' => 'alvo@empresa.test']);
    $manager = app(PermissionManager::class);

    $this->post(route('login'), ['email' => 'alvo@empresa.test', 'password' => 'Senha-Errada-9!']);
    $this->post(route('login'), ['email' => 'inexistente@empresa.test', 'password' => 'Senha-Errada-9!']);
    $this->post(route('login'), ['email' => 'alvo@empresa.test', 'password' => 'Password!123']);
    $this->post(route('logout'));

    $token = Password::broker()->createToken($user);
    $this->post(route('password.store'), [
        'token' => $token, 'email' => $user->email,
        'password' => 'Nova-Senha-2026!', 'password_confirmation' => 'Nova-Senha-2026!',
    ]);

    $manager->setOverride($user, Module::Tenders, A::Delete, PermissionEffect::Allow);
    $manager->assignRole($user, roleOf($company, 'manager'));
    $manager->setActive($user, false);

    $this->artisan('ehda:create-admin', ['email' => 'novo-admin@ehda.test'])
        ->expectsQuestion('Senha do administrador', 'Senha-Muito-Forte-1')
        ->expectsQuestion('Repita a senha', 'Senha-Muito-Forte-1')
        ->assertSuccessful();

    $dump = AuditLog::all()->map->getAttributes()->toJson();

    expect(AuditLog::count())->toBeGreaterThanOrEqual(8)
        ->and($dump)->not->toContain('Senha-Errada-9!')
        ->and($dump)->not->toContain('Password!123')
        ->and($dump)->not->toContain('Nova-Senha-2026!')
        ->and($dump)->not->toContain('Senha-Muito-Forte-1')
        ->and($dump)->not->toContain($token)
        ->and($dump)->not->toContain('alvo@empresa.test')
        ->and($dump)->not->toContain('inexistente@empresa.test')
        ->and($dump)->not->toContain((string) $user->fresh()->password);
});

it('keeps audit rows of company A out of company B (company_id always set on company events)', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $userA = memberFor($a);
    $userB = memberFor($b);

    $this->post(route('login'), ['email' => $userA->email, 'password' => 'Password!123']);
    $this->post(route('logout'));
    $this->post(route('login'), ['email' => $userB->email, 'password' => 'Password!123']);

    expect(AuditLog::where('user_id', $userA->id)->pluck('company_id')->unique()->all())->toBe([$a->id])
        ->and(AuditLog::where('user_id', $userB->id)->pluck('company_id')->unique()->all())->toBe([$b->id]);
});

describe('seeds', function () {
    beforeEach(fn () => config(['ehda.seed_password' => 'Password!123']));

    it('does not duplicate permissions, overwrite customised roles or reactivate users when run again', function () {
        $this->seed(DatabaseSeeder::class);

        $permissions = RolePermission::count();
        $operatorA = Role::withoutGlobalScopes()
            ->where('company_id', Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->value('id'))
            ->where('name', 'Operador')->firstOrFail();

        app(PermissionManager::class)->syncRolePermissions($operatorA, ['tenders' => ['view']]);
        $afterCustom = RolePermission::count();

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        expect($permissions)->toBeGreaterThan(0)
            ->and(RolePermission::count())->toBe($afterCustom)
            ->and($operatorA->fresh()->load('permissions')->permissionMatrix())->toBe(['tenders' => ['view']])
            ->and(User::where('email', 'inativo@empresa-a.test')->value('active'))->toBeFalse()
            ->and(User::where('is_platform_admin', true)->count())->toBe(1)
            ->and(Role::withoutGlobalScopes()->where('is_system_admin', true)->count())->toBe(2)
            ->and(User::count())->toBe(6);
    });

    it('does not create a duplicated default role when a default role was renamed', function () {
        $this->seed(DatabaseSeeder::class);

        $companyA = Company::where('cnpj', DatabaseSeeder::COMPANY_A_CNPJ)->firstOrFail();
        $operatorA = Role::withoutGlobalScopes()->where('company_id', $companyA->id)->where('name', 'Operador')->firstOrFail();
        app(PermissionManager::class)->updateRole($operatorA, 'Operador de campo');

        $this->seed(DatabaseSeeder::class);

        expect(Role::withoutGlobalScopes()->where('company_id', $companyA->id)->count())->toBe(3);
    })->skip('BUG QA-04: DefaultRoles::ensureFor() identifica Gestor/Operador pelo nome traduzido; renomear e rodar o seed de novo cria outro perfil');

    it('queues no e-mails when seeding', function () {
        $this->seed(DatabaseSeeder::class);

        expect(DB::table('jobs')->count())->toBe(0);
    });
});

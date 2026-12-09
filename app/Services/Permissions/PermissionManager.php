<?php

namespace App\Services\Permissions;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Enums\PermissionEffect;
use App\Exceptions\CrossCompanyException;
use App\Exceptions\ProtectedRoleException;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Plans\PlanService;
use App\Support\ActingCompany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Único ponto de escrita de perfis, permissões e ajustes individuais (ADR-0012).
 *
 * Cada mudança roda em transação, vai para audit_logs com o antes/depois e limpa
 * o cache do PermissionResolver. As telas (M6) chamam este serviço depois de
 * autorizar pela RolePolicy/UserPolicy (só o perfil Admin gerencia). As proteções
 * (Admin do sistema somente leitura, último Admin ativo) também valem nos models.
 *
 * SEC-04: com usuário autenticado, o alvo (usuário/perfil/empresa) precisa ser da
 * empresa de quem age; senão CrossCompanyException (404). Sem usuário autenticado
 * (comandos, seeds, jobs) o chamador é código de sistema e já escolheu a empresa.
 */
class PermissionManager
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PermissionResolver $resolver,
    ) {}

    /**
     * Normaliza uma matriz recebida: só módulos/ações existentes, "Ver" ligado
     * automaticamente quando houver qualquer outra ação.
     *
     * @param  array<string, list<string>>  $matrix
     * @return array<string, list<string>>
     */
    public static function normalize(array $matrix): array
    {
        $clean = [];

        foreach (Module::cases() as $module) {
            $actions = [];

            foreach ($module->actions() as $action) {
                if (in_array($action->value, $matrix[$module->value] ?? [], true)) {
                    $actions[] = $action->value;
                }
            }

            if ($actions !== [] && ! in_array(PermissionAction::View->value, $actions, true)) {
                array_unshift($actions, PermissionAction::View->value);
            }

            if ($actions !== []) {
                $clean[$module->value] = $actions;
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, list<string>>  $matrix
     */
    public function syncRolePermissions(Role $role, array $matrix): void
    {
        $this->assertActorCompany($role->company_id);

        if ($role->isSystemAdmin()) {
            throw ProtectedRoleException::systemAdminIsReadOnly();
        }

        $after = self::normalize($matrix);

        DB::transaction(function () use ($role, $after) {
            $role->load('permissions');
            $before = $role->permissionMatrix();

            $role->permissions()->delete();

            foreach ($after as $module => $actions) {
                foreach ($actions as $action) {
                    $role->permissions()->create(['module' => $module, 'action' => $action]);
                }
            }

            $role->load('permissions');

            $this->audit->log('permissions.role_updated', $role, ['before' => $before, 'after' => $after]);
        });

        $this->resolver->forget();
    }

    public function createRole(Company $company, string $name, ?string $description = null): Role
    {
        $this->assertActorCompany($company->getKey());

        return DB::transaction(function () use ($company, $name, $description) {
            $role = new Role(['name' => $name, 'description' => $description]);
            $role->company_id = $company->getKey();
            $role->save();

            $this->audit->log('permissions.role_created', $role, ['after' => ['name' => $name]]);

            return $role;
        });
    }

    public function updateRole(Role $role, string $name, ?string $description = null): void
    {
        $this->assertActorCompany($role->company_id);

        DB::transaction(function () use ($role, $name, $description) {
            $before = ['name' => $role->name, 'description' => $role->description];
            $role->fill(['name' => $name, 'description' => $description])->save();

            $this->audit->log('permissions.role_renamed', $role, ['before' => $before, 'after' => ['name' => $name, 'description' => $description]]);
        });
    }

    public function deleteRole(Role $role): void
    {
        $this->assertActorCompany($role->company_id);

        DB::transaction(function () use ($role) {
            $role->load('permissions');
            $before = ['name' => $role->name, 'permissions' => $role->permissionMatrix()];
            $role->delete();

            $this->audit->log('permissions.role_deleted', $role, ['before' => $before]);
        });

        $this->resolver->forget();
    }

    /**
     * Ajuste individual: Permitir, Negar ou null (herdar do perfil).
     */
    public function setOverride(User $user, Module $module, PermissionAction $action, ?PermissionEffect $effect): void
    {
        $this->assertActorCompany($user->company_id);

        if ($user->isPlatformAdmin()) {
            throw new LogicException('O administrador da plataforma não tem permissões de empresa.');
        }

        if (! $module->supports($action)) {
            throw new LogicException('Ação inexistente para o módulo.');
        }

        DB::transaction(function () use ($user, $module, $action, $effect) {
            $existing = $user->permissionOverrides()
                ->where('module', $module->value)
                ->where('action', $action->value)
                ->first();

            $before = $existing?->effect?->value;

            if ($effect === null) {
                $existing?->delete();
            } elseif ($existing) {
                $existing->update(['effect' => $effect]);
            } else {
                $user->permissionOverrides()->create(['module' => $module->value, 'action' => $action->value, 'effect' => $effect]);
            }

            $this->audit->log('permissions.override_changed', $user, [
                'module' => $module->value,
                'action' => $action->value,
                'before' => $before ?? 'inherit',
                'after' => $effect->value ?? 'inherit',
            ]);
        });

        $user->unsetRelation('permissionOverrides');
        $this->resolver->forget($user);
    }

    public function assignRole(User $user, Role $role): void
    {
        $this->assertActorCompany($user->company_id);
        $this->assertActorCompany($role->company_id);

        DB::transaction(function () use ($user, $role) {
            $this->lockCompany($user);
            $before = $user->role?->name;

            $user->role_id = $role->getKey();
            $user->save();
            $user->setRelation('role', $role);

            $this->audit->log('permissions.user_role_changed', $user, ['before' => $before, 'after' => $role->name]);

            // REV8-03: ajustes individuais não sobrevivem à troca de perfil (privilégio residual invisível).
            $cleared = $user->permissionOverrides()->get(['module', 'action', 'effect']);

            if ($cleared->isNotEmpty()) {
                $user->permissionOverrides()->delete();
                $this->audit->log('permissions.overrides_cleared', $user, [
                    'before' => $cleared->map(fn ($o) => "{$o->module}.{$o->action}:{$o->effect->value}")->all(),
                ]);
            }
        });

        $this->resolver->forget($user);
    }

    public function setActive(User $user, bool $active): void
    {
        $this->assertActorCompany($user->company_id);

        DB::transaction(function () use ($user, $active) {
            $this->lockCompany($user);
            $before = (bool) $user->active;

            // A04a, RA8: reativar respeita o limite do plano; desativar sempre pode.
            if ($active && ! $before) {
                $company = Company::query()->whereKey($user->company_id)->firstOrFail();
                $activeUsers = User::query()->withoutGlobalScopes()->where('company_id', $company->getKey())->where('active', true)->count();

                if ($activeUsers >= app(PlanService::class)->features($company)->maxUsers()) {
                    throw ValidationException::withMessages(['active' => __('plans.users_limit', [
                        'max' => app(PlanService::class)->features($company)->maxUsers(),
                        'plan' => app(PlanService::class)->features($company)->label(),
                    ])]);
                }
            }

            $user->active = $active;

            if (! $active) {
                // REV8-04: reativar não ressuscita o cookie "Manter conectado" dos aparelhos antigos.
                $user->remember_token = Str::random(60);
                $user->remember_issued_at = null;
            }

            $user->save();

            $this->audit->log($active ? 'users.activated' : 'users.deactivated', $user, ['before' => $before, 'after' => $active]);
        });

        $this->resolver->forget($user);
    }

    /**
     * Travar a linha da empresa deve ser a PRIMEIRA leitura da transação (MySQL/InnoDB): ver UserService::update.
     */
    public function lockCompanyFor(User $user): void
    {
        $this->lockCompany($user);
    }

    public function deleteUser(User $user): void
    {
        $this->assertActorCompany($user->company_id);

        DB::transaction(function () use ($user) {
            $this->lockCompany($user);
            $user->delete();

            $this->audit->log('users.deleted', $user, ['before' => ['role' => $user->role?->name]]);
        });

        $this->resolver->forget($user);
    }

    /**
     * Com usuário autenticado, só a própria empresa (o admin da plataforma não usa
     * este serviço: não tem empresa).
     */
    private function assertActorCompany(?int $companyId): void
    {
        $actor = Auth::user();

        if (! $actor instanceof User) {
            return;
        }

        // Admin da plataforma só age na empresa da URL (ADR-0016); usuário de empresa, na própria.
        $allowed = ActingCompany::idFor($actor);

        if ($companyId === null || $allowed === null || (int) $allowed !== (int) $companyId) {
            throw CrossCompanyException::make();
        }
    }

    /**
     * Serializa mudanças de Admin na mesma empresa (MySQL); a checagem do último
     * Admin ativo fica no model User.
     */
    private function lockCompany(User $user): void
    {
        if ($user->company_id !== null) {
            Company::query()->whereKey($user->company_id)->lockForUpdate()->first();
        }
    }
}

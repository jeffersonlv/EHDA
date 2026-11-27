<?php

namespace App\Models;

use App\Enums\Module;
use App\Exceptions\ProtectedRoleException;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perfil da empresa (ADR-0012). O perfil Admin do sistema (is_system_admin) tem
 * acesso total e não pode ser editado nem excluído.
 */
class Role extends Model
{
    public const KEY_ADMIN = 'admin';

    public const KEY_MANAGER = 'manager';

    public const KEY_OPERATOR = 'operator';

    /** @use HasFactory<RoleFactory> */
    use BelongsToCompany, HasFactory, HasPublicUuid;

    /**
     * company_id, is_system_admin e system_key nunca vêm do request.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'description',
    ];

    protected $attributes = [
        'is_system_admin' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_system_admin' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Role $role) {
            if ($role->is_system_admin && static::withoutGlobalScope('company')
                ->where('company_id', $role->company_id)
                ->where('is_system_admin', true)
                ->exists()) {
                throw ProtectedRoleException::duplicatedSystemAdmin();
            }
        });

        static::updating(function (Role $role) {
            if ($role->getOriginal('is_system_admin') || $role->isDirty('is_system_admin')) {
                throw ProtectedRoleException::systemAdminIsReadOnly();
            }

            if ($role->isDirty('system_key')) {
                throw ProtectedRoleException::systemKeyIsReadOnly();
            }
        });

        static::deleting(function (Role $role) {
            if ($role->is_system_admin) {
                throw ProtectedRoleException::systemAdminIsReadOnly();
            }

            if ($role->users()->exists()) {
                throw ProtectedRoleException::inUse();
            }
        });
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isSystemAdmin(): bool
    {
        return (bool) $this->is_system_admin;
    }

    /**
     * Permissões gravadas no perfil (sem o "Ver" implícito), no formato módulo => [ações].
     *
     * @return array<string, list<string>>
     */
    public function permissionMatrix(): array
    {
        $stored = [];

        foreach ($this->permissions as $permission) {
            $stored[$permission->module][$permission->action] = true;
        }

        // Ordem canônica (módulos e ações na ordem dos enums), independente da ordem no banco.
        $matrix = [];

        foreach (Module::cases() as $module) {
            foreach ($module->actions() as $action) {
                if (isset($stored[$module->value][$action->value])) {
                    $matrix[$module->value][] = $action->value;
                }
            }
        }

        return $matrix;
    }
}

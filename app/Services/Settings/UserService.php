<?php

namespace App\Services\Settings;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\PasswordManager;
use App\Services\Permissions\PermissionManager;
use App\Support\ActingCompany;
use Illuminate\Support\Facades\DB;

/**
 * Criar e editar usuários da empresa (M6b, 5.2/5.3). company_id vem do Admin que age, nunca do request.
 */
class UserService
{
    public function __construct(
        private readonly PasswordManager $passwords,
        private readonly PermissionManager $permissions,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{0: User, 1: string} o usuário e a senha provisória (única vez em claro)
     */
    public function create(User $actor, string $name, string $email, Role $role, ?string $phone = null, bool $phoneIsWhatsapp = false): array
    {
        return DB::transaction(function () use ($actor, $name, $email, $role, $phone, $phoneIsWhatsapp) {
            $user = new User(['name' => $name, 'email' => $email]);
            $user->phone = $phone;
            $user->phone_is_whatsapp = $phone !== null && $phoneIsWhatsapp;
            // A empresa vem de quem age: a própria (Admin) ou a da URL (plataforma, ADR-0016); nunca do request.
            $user->company_id = ActingCompany::idFor($actor) ?? throw new \LogicException('Empresa de quem age não definida.');
            $user->role_id = $role->getKey();
            $user->active = true;
            $user->password = PasswordManager::generateTemporary(); // substituída logo abaixo
            $user->save();

            $password = $this->passwords->issueTemporary($user);
            $this->audit->log('users.created', $user, ['role' => $role->name]);

            return [$user, $password];
        });
    }

    public function update(User $user, string $name, Role $role, ?string $phone = null, bool $phoneIsWhatsapp = false): void
    {
        DB::transaction(function () use ($user, $name, $role, $phone, $phoneIsWhatsapp) {
            // REV8-07: o lock da empresa é a primeira instrução da transação; só depois relemos o alvo.
            // O snapshot do InnoDB precisa ser posterior ao lock para a guarda do último Admin enxergar o banco atual.
            // Repetir o teste de duas requisições simultâneas no MySQL da homologação (SQLite ignora FOR UPDATE).
            $this->permissions->lockCompanyFor($user);
            $user->refresh();
            $before = $user->name;

            if ($before !== $name) {
                $user->update(['name' => $name]);
                $this->audit->log('users.updated', $user, ['before' => ['name' => $before], 'after' => ['name' => $name]]);
            }

            // Telefone não vai para a auditoria (LGPD, como nos contatos do fornecedor).
            $flag = $phone !== null && $phoneIsWhatsapp;
            if ($user->phone !== $phone || (bool) $user->phone_is_whatsapp !== $flag) {
                $user->phone = $phone;
                $user->phone_is_whatsapp = $flag;
                $user->save();
            }

            if ((int) $user->role_id !== (int) $role->getKey()) {
                $this->permissions->assignRole($user, $role);
            }
        });
    }
}

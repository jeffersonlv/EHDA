<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Cria (ou atualiza) o administrador da plataforma. A senha é pedida de forma
 * oculta no terminal, para não ficar no histórico do shell nem em arquivos.
 */
class CreateAdmin extends Command
{
    protected $signature = 'ehda:create-admin {email} {--name=Administrador}';

    protected $description = 'Cria ou atualiza o administrador da plataforma (sem empresa)';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => 'required|email|max:190'])->fails()) {
            $this->error('E-mail inválido.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Senha do administrador');
        $confirmation = (string) $this->secret('Repita a senha');

        if ($password === '' || $password !== $confirmation) {
            $this->error('As senhas não conferem.');

            return self::FAILURE;
        }

        if (mb_strlen($password) < 12) {
            $this->error('Use pelo menos 12 caracteres.');

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);

        if ($user->exists && ! $user->isPlatformAdmin()) {
            $this->error('Este e-mail pertence a um usuário de empresa. Use outro e-mail para o administrador.');

            return self::FAILURE;
        }

        $user->name = (string) $this->option('name');
        $user->password = $password;
        $user->is_platform_admin = true;
        $user->company_id = null;
        $user->role_id = null;
        $user->active = true;
        $user->email_verified_at ??= now();
        $user->save();

        AuditLog::record('platform.admin_created', $user, user: $user);

        $this->info("Administrador pronto: {$email}");

        return self::SUCCESS;
    }
}

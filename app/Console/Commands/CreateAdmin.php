<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\SessionTerminator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Cria (ou atualiza) o administrador da plataforma. A senha é pedida de forma
 * oculta no terminal, para não ficar no histórico do shell nem em arquivos.
 */
class CreateAdmin extends Command
{
    protected $signature = 'ehda:create-admin {email} {--name=Administrador}';

    protected $description = 'Cria ou atualiza o administrador da plataforma (sem empresa)';

    public function handle(SessionTerminator $sessions): int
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

        // SEC-06: mesma regra de senha forte do sistema (Password::defaults()), com mínimo de 12.
        $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', 'min:12', 'max:200', Password::defaults()]]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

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

        if ($user->exists) {
            // Senha trocada: invalida "Manter conectado" e sessões abertas do admin.
            $user->remember_token = null;
            $user->remember_issued_at = null;
        }

        $user->save();

        if (! $user->wasRecentlyCreated) {
            $sessions->terminateAll($user);
        }

        // S-03: criação e troca de senha de admin existente ficam distintas na trilha.
        AuditLog::record($user->wasRecentlyCreated ? 'platform.admin_created' : 'platform.admin_password_changed', $user, user: $user);

        $this->info("Administrador pronto: {$email}");

        return self::SUCCESS;
    }
}

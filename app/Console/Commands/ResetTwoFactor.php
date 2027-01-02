<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoFactor\TwoFactorReset;
use Illuminate\Console\Command;

/**
 * Saída de emergência do admin da plataforma, que não tem quem retire o código por ele na tela (ADR-0029).
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'ehda:reset-two-factor {email}';

    protected $description = 'Retira o login em duas etapas de um usuário';

    public function handle(TwoFactorReset $reset): int
    {
        $user = User::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error('Usuário não encontrado.');

            return self::FAILURE;
        }

        $this->info($reset->handle($user) ? 'Login em duas etapas retirado.' : 'O usuário não usava o login em duas etapas.');

        return self::SUCCESS;
    }
}

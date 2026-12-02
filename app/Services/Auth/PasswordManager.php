<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SessionTerminator;
use Illuminate\Support\Str;

/**
 * Senhas provisórias e troca de senha (M6b, 5.3). Só o hash vai para o banco; a senha em
 * claro existe apenas no retorno de issueTemporary() e nunca é auditada nem registrada em log.
 */
class PasswordManager
{
    public const TEMPORARY_LENGTH = 14;

    public const TEMPORARY_DAYS = 7;

    /** Sem 0, O, 1, l, I (ambíguos). */
    private const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LOWER = 'abcdefghijkmnopqrstuvwxyz';

    private const DIGITS = '23456789';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SessionTerminator $sessions,
    ) {}

    public static function generateTemporary(): string
    {
        $all = self::UPPER.self::LOWER.self::DIGITS;
        $chars = [self::pick(self::UPPER), self::pick(self::LOWER), self::pick(self::DIGITS)];

        while (count($chars) < self::TEMPORARY_LENGTH) {
            $chars[] = self::pick($all);
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Grava uma senha provisória (hash), exige troca no próximo acesso e vence em 7 dias.
     * Devolve a senha em claro para ser mostrada uma única vez.
     */
    public function issueTemporary(User $user): string
    {
        $password = self::generateTemporary();

        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(self::TEMPORARY_DAYS),
            'password_changed_at' => null,
            'remember_token' => Str::random(60),
        ])->save();

        return $password;
    }

    /**
     * Redefinição pelo Admin da empresa: nova provisória, sessões do usuário encerradas.
     */
    public function resetByAdmin(User $target, string $auditAction = 'users.password_reset_by_admin'): string
    {
        $password = $this->issueTemporary($target);
        $this->sessions->terminateAll($target);
        $this->audit->log($auditAction, $target);

        return $password;
    }

    /**
     * Troca feita pelo próprio usuário: limpa as marcas e encerra as outras sessões.
     */
    public function change(User $user, #[\SensitiveParameter] string $password, string $currentSessionId): void
    {
        $this->clearTemporary($user, $password);
        $this->sessions->terminateOthers($user, $currentSessionId);
        $this->audit->log('users.password_changed', $user);
    }

    /**
     * Fluxo "Esqueci a senha": ao concluir, a provisória deixa de valer.
     */
    public function clearTemporary(User $user, #[\SensitiveParameter] string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
    }

    private static function pick(string $alphabet): string
    {
        return $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
}

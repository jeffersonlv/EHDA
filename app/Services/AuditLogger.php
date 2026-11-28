<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Registra ações em audit_logs (OWASP A09).
 *
 * Nunca grava senhas, tokens ou segredos: chaves sensíveis são removidas de meta.
 */
class AuditLogger
{
    private const SENSITIVE = ['password', 'token', 'secret', 'key', 'hash'];

    /**
     * Auditoria automática dos models (Concerns\Auditable) desligada — só para o seed de demonstração.
     */
    private static bool $modelEventsMuted = false;

    /**
     * Executa $callback sem a auditoria automática de models (seed de demonstração).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutModelEvents(callable $callback): mixed
    {
        $previous = self::$modelEventsMuted;
        self::$modelEventsMuted = true;

        try {
            return $callback();
        } finally {
            self::$modelEventsMuted = $previous;
        }
    }

    public static function modelEventsMuted(): bool
    {
        return self::$modelEventsMuted;
    }

    public function log(string $action, ?Model $subject = null, array $meta = [], ?User $user = null): AuditLog
    {
        return AuditLog::record($action, $subject, $this->clean($meta), $user);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function clean(array $meta): array
    {
        foreach ($meta as $name => $value) {
            if (is_string($name) && preg_match('/'.implode('|', self::SENSITIVE).'/i', $name)) {
                unset($meta[$name]);
            } elseif (is_array($value)) {
                $meta[$name] = $this->clean($value);
            }
        }

        return $meta;
    }
}

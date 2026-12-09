<?php

namespace App\Services\Mcp;

use App\Models\AuditLog;
use App\Models\McpToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Emissão, busca e revogação dos tokens pessoais do MCP (A04c §3 itens 3 e 4).
 * O token em claro só existe na resposta da emissão; o banco guarda o SHA-256.
 */
class McpTokenService
{
    public const PREFIX = 'ehda_mcp_';

    /**
     * @return array{token: McpToken, plain: string}
     */
    public const ABILITIES = ['read', 'write'];

    public function issue(User $user, string $name, CarbonImmutable $expiresAt, string $ability = 'read'): array
    {
        if (! in_array($ability, self::ABILITIES, true)) {
            throw new \InvalidArgumentException('Permissão de token desconhecida.');
        }

        $plain = self::PREFIX.Str::random(40);

        $token = new McpToken(['name' => $name, 'expires_at' => $expiresAt]);
        $token->company_id = $user->company_id;
        $token->user_id = $user->getKey();
        $token->token_hash = self::hash($plain);
        $token->prefix = substr($plain, 0, 16);
        $token->ability = $ability;
        $token->save();

        AuditLog::record('mcp.token_created', $token, ['name' => $name, 'ability' => $ability, 'expires_at' => $expiresAt->toIso8601String()], $user);

        return ['token' => $token, 'plain' => $plain];
    }

    /**
     * Busca sem o escopo global de empresa: a autenticação chega sem usuário logado (fail closed: só
     * o hash exato e um token ainda válido casam).
     */
    public function findUsable(string $plain, CarbonImmutable $now): ?McpToken
    {
        if (! str_starts_with($plain, self::PREFIX)) {
            return null;
        }

        $token = McpToken::query()->withoutGlobalScope('company')
            ->where('token_hash', self::hash($plain))
            ->first();

        return $token?->isUsable($now) ? $token : null;
    }

    public function revoke(McpToken $token, User $actor): void
    {
        $token->forceFill(['revoked_at' => now()])->save();

        AuditLog::record('mcp.token_revoked', $token, ['name' => $token->name], $actor);
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}

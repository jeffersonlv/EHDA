<?php

namespace App\Services\Mcp;

use App\Http\Controllers\Oauth\OauthMetadataController;
use App\Models\Company;
use App\Models\McpToken;
use App\Models\User;
use App\Services\Plans\PlanService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Decide se um token pode usar o MCP agora (A04c §3 itens 3 a 6). Usado pelo middleware de cada chamada
 * e pelo botão "Testar" da tela. Toda regra de plano e de acesso mora aqui, em um lugar só.
 *
 * Causas (códigos estáveis, a tela traduz): token_invalid, user_inactive, support_access,
 * suspended, grace, plan_without_ia.
 */
class McpAccess
{
    /** Chave de cache marcada durante "Acessar como" (ADR-0016), por 60 minutos. */
    public static function supportKey(int $userId): string
    {
        return 'support-access:user:'.$userId;
    }

    /**
     * @return array{ok: true, token: McpToken, user: User, company: Company}|array{ok: false, status: int, cause: string}
     */
    public function authenticate(?string $plain, CarbonImmutable $now): array
    {
        $token = $plain === null || $plain === '' ? null : app(McpTokenService::class)->findUsable($plain, $now);

        if ($token === null) {
            return $this->denied(401, 'token_invalid');
        }

        // Token emitido por OAuth só vale para este servidor (audience, RFC 8707; A07).
        if ($token->audience !== null && $token->audience !== OauthMetadataController::resource()) {
            return $this->denied(401, 'token_invalid');
        }

        $user = User::query()->find($token->user_id);

        if ($user === null || $user->isPlatformAdmin() || ! $user->canSignIn() || $user->company === null) {
            return $this->denied(403, 'user_inactive');
        }

        if (Cache::has(self::supportKey($user->getKey()))) {
            return $this->denied(403, 'support_access');
        }

        $plans = app(PlanService::class);
        $company = $user->company;

        if ($plans->resolve($company, $now)['suspended']) {
            return $this->denied(403, 'suspended');
        }

        // Dentro do prazo de 10 dias (vencimento manual ou atraso): nenhum dado sai pelo MCP (A04c §3, regra do Jef).
        if ($plans->exportsBlocked($company, $now)) {
            return $this->denied(403, 'grace');
        }

        if (! $plans->features($company, $now)->mcp()) {
            return $this->denied(403, 'plan_without_ia');
        }

        return ['ok' => true, 'token' => $token, 'user' => $user, 'company' => $company];
    }

    /**
     * @return array{ok: false, status: int, cause: string}
     */
    private function denied(int $status, string $cause): array
    {
        return ['ok' => false, 'status' => $status, 'cause' => $cause];
    }
}

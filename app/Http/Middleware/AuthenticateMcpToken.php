<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Oauth\OauthMetadataController;
use App\Services\Mcp\McpAccess;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrada do MCP (A04c §3). Lê o token só do cabeçalho Authorization (nunca da URL nem do corpo),
 * aplica plano, suporte e limites, e define o usuário da chamada: daí em diante valem as mesmas
 * permissões e os mesmos escopos de empresa da web.
 */
class AuthenticateMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $now = CarbonImmutable::now('UTC');
        $plain = $this->bearer($request);

        $access = app(McpAccess::class)->authenticate($plain, $now);

        if ($access['ok'] === false) {
            return $this->error($access['status'], $access['cause']);
        }

        $token = $access['token'];
        $key = (string) $token->getKey();

        if (! RateLimiter::attempt('mcp-minute:'.$key, (int) config('mcp.calls_per_minute'), fn () => true, 60)) {
            return $this->error(429, 'rate_limited_minute');
        }

        if (! RateLimiter::attempt('mcp-day:'.$key, (int) config('mcp.calls_per_day'), fn () => true, 86400)) {
            return $this->error(429, 'rate_limited_day');
        }

        $token->forceFill(['last_used_at' => $now])->saveQuietly();

        Auth::setUser($access['user']);
        $request->setUserResolver(fn () => $access['user']);
        $request->attributes->set('mcp_token', $token);

        return $next($request);
    }

    private function bearer(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');

        return preg_match('/^Bearer\s+(\S+)$/', $header, $m) === 1 ? $m[1] : null;
    }

    private function error(int $status, string $cause): JsonResponse
    {
        $message = __('mcp.causes.'.$cause);

        $challenge = 'Bearer resource_metadata="'.OauthMetadataController::resourceMetadataUrl().'", scope="mcp:read"';

        return response()->json([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => $status, 'message' => $message, 'data' => ['cause' => $cause]],
        ], $status)->header('WWW-Authenticate', $challenge);
    }
}

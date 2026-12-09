<?php

namespace App\Http\Controllers\Oauth;

use App\Http\Controllers\Controller;
use App\Models\OauthClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Registro dinâmico de cliente (RFC 7591) para o MCP (A07). Cliente público com PKCE: sem segredo.
 * Limite por IP contra cadastro em massa.
 */
class OauthRegisterController extends Controller
{
    public const REGISTRATIONS_PER_HOUR = 10;

    public function __invoke(Request $request): JsonResponse
    {
        $key = 'oauth-register:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::REGISTRATIONS_PER_HOUR)) {
            return $this->error('too_many_requests', 'Muitos cadastros deste endereço. Tente mais tarde.', 429);
        }

        $validator = Validator::make($request->json()->all(), [
            'client_name' => ['required', 'string', 'max:80'],
            'redirect_uris' => ['required', 'array', 'min:1', 'max:5'],
            'redirect_uris.*' => ['required', 'string', 'max:255'],
            'token_endpoint_auth_method' => ['nullable', 'in:none'],
            'grant_types' => ['nullable', 'array'],
            'grant_types.*' => ['in:authorization_code,refresh_token'],
            'response_types' => ['nullable', 'array'],
            'response_types.*' => ['in:code'],
        ]);

        if ($validator->fails()) {
            return $this->error('invalid_client_metadata', 'Metadados do cliente inválidos.', 400);
        }

        $uris = $request->json('redirect_uris');

        foreach ($uris as $uri) {
            if (! self::isAllowedRedirect($uri)) {
                return $this->error('invalid_redirect_uri', 'Endereço de retorno não permitido.', 400);
            }
        }

        RateLimiter::hit($key, 3600);

        $client = OauthClient::create([
            'client_id' => (string) Str::uuid(),
            'name' => $request->json('client_name'),
            'redirect_uris' => array_values(array_unique($uris)),
            'created_ip' => $request->ip(),
        ]);

        return response()->json([
            'client_id' => $client->client_id,
            'client_name' => $client->name,
            'redirect_uris' => $client->redirect_uris,
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
        ], 201);
    }

    /** HTTPS, ou http apenas para localhost (cliente instalado na máquina do usuário). */
    public static function isAllowedRedirect(string $uri): bool
    {
        $parts = parse_url($uri);

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || isset($parts['fragment'])) {
            return false;
        }

        if ($parts['scheme'] === 'https') {
            return true;
        }

        return $parts['scheme'] === 'http' && in_array($parts['host'], ['localhost', '127.0.0.1'], true);
    }

    private function error(string $code, string $description, int $status): JsonResponse
    {
        return response()->json(['error' => $code, 'error_description' => $description], $status);
    }
}

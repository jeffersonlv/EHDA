<?php

namespace App\Http\Controllers\Oauth;

use App\Http\Controllers\Controller;
use App\Models\OauthClient;
use App\Services\Mcp\OauthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Endpoint de token do OAuth do MCP (A07): authorization_code com PKCE e refresh_token com rotação. */
class OauthTokenController extends Controller
{
    public function __invoke(Request $request, OauthService $oauth): JsonResponse
    {
        $client = OauthClient::query()->where('client_id', (string) $request->input('client_id'))->first();

        if ($client === null) {
            return $this->error('invalid_client', 401);
        }

        $result = match ($request->input('grant_type')) {
            'authorization_code' => $oauth->exchangeCode(
                (string) $request->input('code'),
                $client,
                (string) $request->input('redirect_uri'),
                (string) $request->input('code_verifier'),
                (string) $request->input('resource'),
            ),
            'refresh_token' => $oauth->refresh((string) $request->input('refresh_token'), $client),
            default => 'unsupported_grant_type',
        };

        if (is_string($result)) {
            return $this->error($result, 400);
        }

        return response()->json([
            'access_token' => $result['access'],
            'token_type' => 'Bearer',
            'expires_in' => OauthService::ACCESS_TTL_MINUTES * 60,
            'refresh_token' => $result['refresh'],
            'scope' => $result['ability'] === 'write' ? 'mcp:read mcp:write' : 'mcp:read',
        ])->header('Cache-Control', 'no-store')->header('Pragma', 'no-cache');
    }

    private function error(string $code, int $status): JsonResponse
    {
        return response()->json(['error' => $code], $status)->header('Cache-Control', 'no-store');
    }
}

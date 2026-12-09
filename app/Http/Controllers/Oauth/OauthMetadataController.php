<?php

namespace App\Http\Controllers\Oauth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Metadados de descoberta do OAuth do MCP (A07): RFC 9728 (recurso) e RFC 8414 (servidor de autorização).
 * O issuer é o domínio canônico do aplicativo; o recurso é o endereço canônico de /mcp.
 */
class OauthMetadataController extends Controller
{
    public const MCP_PATH = '/mcp';

    public const SCOPES = ['mcp:read', 'mcp:write'];

    public static function issuer(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public static function resource(): string
    {
        return self::issuer().self::MCP_PATH;
    }

    public static function resourceMetadataUrl(): string
    {
        return self::issuer().'/.well-known/oauth-protected-resource';
    }

    public function protectedResource(): JsonResponse
    {
        return response()->json([
            'resource' => self::resource(),
            'authorization_servers' => [self::issuer()],
            'scopes_supported' => self::SCOPES,
            'bearer_methods_supported' => ['header'],
        ])->header('Cache-Control', 'public, max-age=3600');
    }

    public function authorizationServer(): JsonResponse
    {
        return response()->json([
            'issuer' => self::issuer(),
            'authorization_endpoint' => self::issuer().'/oauth/authorize',
            'token_endpoint' => self::issuer().'/oauth/token',
            'registration_endpoint' => self::issuer().'/oauth/register',
            'scopes_supported' => self::SCOPES,
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'authorization_response_iss_parameter_supported' => true,
        ])->header('Cache-Control', 'public, max-age=3600');
    }
}

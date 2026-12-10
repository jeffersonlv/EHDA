<?php

namespace App\Services\Mcp;

use App\Http\Controllers\Oauth\OauthMetadataController;
use App\Models\AuditLog;
use App\Models\McpToken;
use App\Models\OauthAuthCode;
use App\Models\OauthClient;
use App\Models\User;
use App\Services\Plans\PlanService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Núcleo do OAuth do MCP (A07): códigos de uso único com PKCE S256, troca por token e refresh com rotação.
 * O token emitido vira um McpToken comum: mesmas permissões, plano, auditoria e isolamento do token pessoal.
 */
class OauthService
{
    public const SCOPES = ['mcp:read', 'mcp:write'];

    public const CODE_TTL_SECONDS = 60;

    public const ACCESS_TTL_MINUTES = 60;

    public const REFRESH_TTL_DAYS = 30;

    public const REFRESH_PREFIX = 'ehda_mcr_';

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** Escopos conhecidos pedidos; desconhecidos são ignorados. Sem nenhum conhecido, vale leitura. */
    public function parseScopes(?string $scope): array
    {
        $asked = array_values(array_unique(array_filter(preg_split('/\s+/', trim((string) $scope)) ?: [])));
        $known = array_values(array_intersect($asked, self::SCOPES));

        return $known === [] ? ['mcp:read'] : $known;
    }

    public function redirectAllowed(OauthClient $client, string $uri): bool
    {
        return in_array($uri, $client->redirect_uris ?? [], true);
    }

    public function challengeFor(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    public function verifyPkce(string $verifier, string $challenge): bool
    {
        if (! preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier)) {
            return false;
        }

        return hash_equals($challenge, $this->challengeFor($verifier));
    }

    public function canIssueFor(User $user): bool
    {
        $company = $user->company;

        return $company !== null
            && $user->canSignIn()
            && $user->canManageCompany()
            && app(PlanService::class)->features($company, CarbonImmutable::now('UTC'))->mcp();
    }

    /** @return string código em claro, mostrado só na URL de retorno */
    public function issueCode(OauthClient $client, User $user, array $grant): string
    {
        $code = Str::random(48);

        OauthAuthCode::create([
            'code_hash' => self::hash($code),
            'oauth_client_id' => $client->getKey(),
            'user_id' => $user->getKey(),
            'company_id' => $user->company_id,
            'redirect_uri' => $grant['redirect_uri'],
            'code_challenge' => $grant['code_challenge'],
            'resource' => $grant['resource'],
            'ability' => $grant['ability'],
            'expires_at' => CarbonImmutable::now('UTC')->addSeconds(self::CODE_TTL_SECONDS),
        ]);

        return $code;
    }

    /**
     * Troca o código por tokens. Retorna array com os tokens, ou string com o código de erro OAuth.
     *
     * @return array{access: string, refresh: string, ability: string}|string
     */
    public function exchangeCode(string $code, OauthClient $client, string $redirectUri, string $verifier, string $resource): array|string
    {
        return DB::transaction(function () use ($code, $client, $redirectUri, $verifier, $resource) {
            $row = OauthAuthCode::query()->where('code_hash', self::hash($code))->lockForUpdate()->first();

            if ($row === null) {
                return 'invalid_grant';
            }

            // Reuso de código: revoga o token que ele já emitiu (RFC 6749 §4.1.2).
            if ($row->used_at !== null) {
                if ($row->issued_token_id !== null) {
                    McpToken::query()->withoutGlobalScope('company')->whereKey($row->issued_token_id)
                        ->update(['revoked_at' => CarbonImmutable::now('UTC')]);
                }

                return 'invalid_grant';
            }

            // Qualquer tentativa com o código o consome, válida ou não.
            $row->forceFill(['used_at' => CarbonImmutable::now('UTC')])->save();

            $now = CarbonImmutable::now('UTC');

            if ($row->expires_at->toImmutable()->lte($now)
                || (int) $row->oauth_client_id !== (int) $client->getKey()
                || $row->redirect_uri !== $redirectUri
                || $row->resource !== $resource
                || ! $this->verifyPkce($verifier, $row->code_challenge)) {
                return 'invalid_grant';
            }

            $user = User::query()->find($row->user_id);

            if ($user === null || ! $this->canIssueFor($user)) {
                return 'invalid_grant';
            }

            $minted = $this->mint($user, $client, $row->ability, null);

            $row->forceFill(['issued_token_id' => $minted['token']->getKey()])->save();

            AuditLog::record('mcp.oauth_connected', $minted['token'], ['client' => $client->name, 'ability' => $row->ability], $user);

            return ['access' => $minted['access'], 'refresh' => $minted['refresh'], 'ability' => $row->ability];
        });
    }

    /**
     * Rotaciona o refresh token. Retorna array com os novos tokens, ou string com o código de erro OAuth.
     *
     * @return array{access: string, refresh: string, ability: string}|string
     */
    public function refresh(string $refresh, OauthClient $client): array|string
    {
        return DB::transaction(function () use ($refresh, $client) {
            $now = CarbonImmutable::now('UTC');
            $hash = self::hash($refresh);

            $token = McpToken::query()->withoutGlobalScope('company')
                ->where('refresh_token_hash', $hash)
                ->lockForUpdate()
                ->first();

            // Reuso de um refresh já rotacionado: a cadeia inteira é revogada (RFC 6819 §5.2.2.3).
            // Só vale para o mesmo cliente; outro cliente recebe apenas invalid_grant.
            if ($token === null) {
                $stale = McpToken::query()->withoutGlobalScope('company')
                    ->where('previous_refresh_token_hash', $hash)
                    ->lockForUpdate()
                    ->first();

                if ($stale !== null && $stale->revoked_at === null && (int) $stale->oauth_client_id === (int) $client->getKey()) {
                    $stale->forceFill(['revoked_at' => $now])->save();

                    AuditLog::record('mcp.oauth_reuse_detected', $stale, ['client' => $client->name]);
                }

                return 'invalid_grant';
            }

            if ($token->revoked_at !== null
                || (int) $token->oauth_client_id !== (int) $client->getKey()
                || $token->refresh_expires_at === null
                || $token->refresh_expires_at->toImmutable()->lte($now)) {
                return 'invalid_grant';
            }

            $user = User::query()->find($token->user_id);

            if ($user === null || ! $this->canIssueFor($user)) {
                return 'invalid_grant';
            }

            $minted = $this->mint($user, $client, $token->ability, $token);

            return ['access' => $minted['access'], 'refresh' => $minted['refresh'], 'ability' => $token->ability];
        });
    }

    /**
     * Cria ou rotaciona um McpToken OAuth. Só o hash do access e do refresh é gravado.
     *
     * @return array{token: McpToken, access: string, refresh: string}
     */
    private function mint(User $user, OauthClient $client, string $ability, ?McpToken $existing): array
    {
        $now = CarbonImmutable::now('UTC');
        $access = McpTokenService::PREFIX.Str::random(40);
        $refresh = self::REFRESH_PREFIX.Str::random(48);

        $token = $existing ?? new McpToken;

        if ($existing === null) {
            $token->name = Str::limit($client->name, 70, '').' (OAuth)';
            $token->company_id = $user->company_id;
            $token->user_id = $user->getKey();
            $token->oauth_client_id = $client->getKey();
            $token->ability = $ability;
        }

        $token->token_hash = McpTokenService::hash($access);
        $token->prefix = substr($access, 0, 16);
        $token->expires_at = $now->addMinutes(self::ACCESS_TTL_MINUTES);
        $token->audience = OauthMetadataController::resource();
        if ($existing !== null) {
            // Guarda o hash trocado para detectar reuso depois (ver refresh()).
            $token->previous_refresh_token_hash = $token->refresh_token_hash;
        }
        $token->refresh_token_hash = self::hash($refresh);
        $token->refresh_expires_at = $now->addDays(self::REFRESH_TTL_DAYS);
        $token->save();

        return ['token' => $token, 'access' => $access, 'refresh' => $refresh];
    }
}

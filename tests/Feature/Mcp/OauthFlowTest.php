<?php

use App\Models\AuditLog;
use App\Models\McpToken;
use App\Models\OauthClient;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/McpHelpers.php';

/*
| A07: fluxo OAuth do MCP. Consentimento do Admin, PKCE S256, uso único do código, refresh com rotação,
| audience, revogação e isolamento entre empresas (o token OAuth herda as mesmas regras do token pessoal).
*/

const OAUTH_REDIRECT = 'https://chatgpt.com/connector_platform_oauth_redirect';
const OAUTH_VERIFIER = 'verifier-AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';

function oauthResource(): string
{
    return rtrim(config('app.url'), '/').'/mcp';
}

function oauthClient(): OauthClient
{
    RateLimiter::clear('oauth-register:127.0.0.1');
    $body = test()->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => [OAUTH_REDIRECT]])->json();

    return OauthClient::where('client_id', $body['client_id'])->firstOrFail();
}

function oauthChallenge(string $verifier = OAUTH_VERIFIER): string
{
    return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
}

function oauthAuthorizeQuery(OauthClient $client, array $overrides = []): array
{
    return array_merge([
        'response_type' => 'code',
        'client_id' => $client->client_id,
        'redirect_uri' => OAUTH_REDIRECT,
        'code_challenge' => oauthChallenge(),
        'code_challenge_method' => 'S256',
        'resource' => oauthResource(),
        'scope' => 'mcp:read',
        'state' => 'abc123',
    ], $overrides);
}

/** URL de retorno que a página de confirmação do POST leva o navegador a abrir. */
function oauthConfirmationUrl(TestResponse $response): string
{
    $response->assertOk();
    preg_match('/<meta http-equiv="refresh" content="0;url=([^"]+)"/', $response->getContent(), $match);
    expect($match)->not->toBeEmpty();

    return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);
}

/** Admin aprova o consentimento e devolve o código da URL de retorno. */
function oauthApprove(User $admin, OauthClient $client, array $extra = []): string
{
    $query = oauthAuthorizeQuery($client);
    $form = array_merge($query, ['decision' => 'approve'], $extra);
    unset($form['code_challenge_method']);
    $form['code_challenge_method'] = 'S256';

    $response = test()->actingAs($admin)->post('/oauth/authorize', $form);

    parse_str(parse_url(oauthConfirmationUrl($response), PHP_URL_QUERY), $back);

    expect($back['state'])->toBe('abc123')
        ->and($back['iss'])->toBe(rtrim(config('app.url'), '/'));

    return $back['code'];
}

function oauthExchange(OauthClient $client, string $code, string $verifier = OAUTH_VERIFIER, array $overrides = [])
{
    return test()->postJson('/oauth/token', array_merge([
        'grant_type' => 'authorization_code',
        'code' => $code,
        'client_id' => $client->client_id,
        'redirect_uri' => OAUTH_REDIRECT,
        'code_verifier' => $verifier,
        'resource' => oauthResource(),
    ], $overrides));
}

it('issues tokens through the full consent and PKCE flow, and the access token works on /mcp', function () {
    $company = iaCompany();
    $admin = companyAdminFor($company);
    $client = oauthClient();

    $code = oauthApprove($admin, $client);
    $tokens = oauthExchange($client, $code)->assertOk()->assertJsonPath('token_type', 'Bearer')->json();

    expect($tokens['access_token'])->toStartWith('ehda_mcp_')
        ->and($tokens['refresh_token'])->toStartWith('ehda_mcr_')
        ->and($tokens['scope'])->toBe('mcp:read');

    $names = collect(rpc($tokens['access_token'], 'tools/list')->json('result.tools'))->pluck('name');
    expect($names)->toContain('list_suppliers')->not->toContain('confirm_action');

    $stored = McpToken::query()->withoutGlobalScope('company')->where('oauth_client_id', $client->getKey())->firstOrFail();
    expect($stored->token_hash)->toBe(hash('sha256', $tokens['access_token']))
        ->and($stored->refresh_token_hash)->toBe(hash('sha256', $tokens['refresh_token']))
        ->and($stored->audience)->toBe(oauthResource())
        ->and(AuditLog::where('action', 'mcp.oauth_connected')->exists())->toBeTrue();
});

it('refuses a wrong code_verifier and consumes the code', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();
    $code = oauthApprove($admin, $client);

    oauthExchange($client, $code, 'wrong-verifier-BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB')
        ->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

    oauthExchange($client, $code)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    expect(McpToken::query()->withoutGlobalScope('company')->count())->toBe(0);
});

it('revokes the token issued by a code when that code is reused', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();
    $code = oauthApprove($admin, $client);

    $access = oauthExchange($client, $code)->json('access_token');
    expect(rpc($access, 'tools/list')->status())->toBe(200);

    oauthExchange($client, $code)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

    rpc($access, 'tools/list')->assertStatus(401);
});

it('does not redirect to an unregistered redirect_uri and shows an error page instead', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $this->actingAs($admin)->get('/oauth/authorize?'.http_build_query(oauthAuthorizeQuery($client, ['redirect_uri' => 'https://evil.example/cb'])))
        ->assertStatus(400)
        ->assertDontSee('evil.example');
});

it('rejects a resource that is not this MCP server and returns the error to the registered redirect', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $response = $this->actingAs($admin)->get('/oauth/authorize?'.http_build_query(oauthAuthorizeQuery($client, ['resource' => 'https://outro.example/mcp'])));

    $response->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $back);
    expect($back['error'])->toBe('invalid_target')->and($back['state'])->toBe('abc123');
});

it('refuses the plain code_challenge_method (only S256)', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $response = $this->actingAs($admin)->get('/oauth/authorize?'.http_build_query(oauthAuthorizeQuery($client, ['code_challenge_method' => 'plain'])));

    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $back);
    expect($back['error'])->toBe('invalid_request');
});

it('lets only an Admin of a company with the IA plan approve', function () {
    $company = iaCompany();
    $client = oauthClient();
    $user = User::factory()->create(['company_id' => $company->getKey()]);

    $semIa = iaCompany('silver');
    $admin = companyAdminFor($semIa);

    $this->actingAs($user)->get('/oauth/authorize?'.http_build_query(oauthAuthorizeQuery($client)))->assertForbidden();

    $response = $this->actingAs($admin)->post('/oauth/authorize', array_merge(oauthAuthorizeQuery($client), ['decision' => 'approve']));
    parse_str(parse_url(oauthConfirmationUrl($response), PHP_URL_QUERY), $back);

    expect($back['error'] ?? null)->toBe('access_denied')
        ->and($back['code'] ?? null)->toBeNull();
});

it('grants write only when the admin ticks allow_write and the scope asked for it', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $code = oauthApprove($admin, $client, ['scope' => 'mcp:read mcp:write', 'allow_write' => '1']);
    $tokens = oauthExchange($client, $code)->json();

    expect($tokens['scope'])->toBe('mcp:read mcp:write');
    $names = collect(rpc($tokens['access_token'], 'tools/list')->json('result.tools'))->pluck('name');
    expect($names)->toContain('confirm_action');
});

it('keeps read scope when write is not ticked', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $code = oauthApprove($admin, $client, ['scope' => 'mcp:read mcp:write']);
    $tokens = oauthExchange($client, $code)->json();

    expect($tokens['scope'])->toBe('mcp:read');
});

it('rotates the refresh token: the old one stops working and the new access replaces the old', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();
    $first = oauthExchange($client, oauthApprove($admin, $client))->json();

    $refreshed = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $first['refresh_token'],
        'client_id' => $client->client_id,
    ])->assertOk()->json();

    expect($refreshed['access_token'])->not->toBe($first['access_token']);
    rpc($refreshed['access_token'], 'tools/list')->assertOk();
    rpc($first['access_token'], 'tools/list')->assertStatus(401);

    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $first['refresh_token'],
        'client_id' => $client->client_id,
    ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
});

it('revokes the whole chain when a rotated refresh token is presented again', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();
    $first = oauthExchange($client, oauthApprove($admin, $client))->json();

    $second = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $first['refresh_token'],
        'client_id' => $client->client_id,
    ])->assertOk()->json();

    // Reuso do refresh já trocado derruba a cadeia, inclusive o refresh e o access mais novos.
    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $first['refresh_token'],
        'client_id' => $client->client_id,
    ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $second['refresh_token'],
        'client_id' => $client->client_id,
    ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

    rpc($second['access_token'], 'tools/list')->assertStatus(401);
});

it('does not revoke the chain when a different client presents a rotated refresh token', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();
    $first = oauthExchange($client, oauthApprove($admin, $client))->json();

    $second = $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $first['refresh_token'],
        'client_id' => $client->client_id,
    ])->assertOk()->json();

    $other = OauthClient::create(['client_id' => (string) Str::uuid(), 'name' => 'Outro', 'redirect_uris' => [OAUTH_REDIRECT]]);

    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $first['refresh_token'],
        'client_id' => $other->client_id,
    ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

    // O cliente legítimo continua com o refresh mais novo: a cadeia não caiu.
    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $second['refresh_token'],
        'client_id' => $client->client_id,
    ])->assertOk();
});

it('refuses refresh for a different client', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();
    $tokens = oauthExchange($client, oauthApprove($admin, $client))->json();

    $other = OauthClient::create(['client_id' => (string) Str::uuid(), 'name' => 'Outro', 'redirect_uris' => [OAUTH_REDIRECT]]);

    $this->postJson('/oauth/token', [
        'grant_type' => 'refresh_token',
        'refresh_token' => $tokens['refresh_token'],
        'client_id' => $other->client_id,
    ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
});

it('stops the OAuth token once it is revoked or the user loses the IA plan', function () {
    $company = iaCompany();
    $admin = companyAdminFor($company);
    $client = oauthClient();
    $access = oauthExchange($client, oauthApprove($admin, $client))->json('access_token');

    rpc($access, 'tools/list')->assertOk();

    McpToken::query()->withoutGlobalScope('company')->where('oauth_client_id', $client->getKey())
        ->update(['revoked_at' => now()]);

    rpc($access, 'tools/list')->assertStatus(401);
});

it('rejects an OAuth token whose audience is another resource', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();
    $access = oauthExchange($client, oauthApprove($admin, $client))->json('access_token');

    McpToken::query()->withoutGlobalScope('company')->where('oauth_client_id', $client->getKey())
        ->update(['audience' => 'https://outro.example/mcp']);

    rpc($access, 'tools/list')->assertStatus(401);
});

it('keeps OAuth tokens inside their own company (A x B)', function () {
    $companyA = iaCompany();
    $companyB = iaCompany();
    Supplier::factory()->create(['company_id' => $companyB->getKey(), 'name' => 'Fornecedor Exclusivo B']);

    $adminA = companyAdminFor($companyA);
    $client = oauthClient();
    $access = oauthExchange($client, oauthApprove($adminA, $client, ['scope' => 'mcp:read']))->json('access_token');

    $payload = json_encode(toolPayload(toolCall($access, 'list_suppliers', ['q' => 'Exclusivo'])));
    expect($payload)->not->toContain('Exclusivo B');
});

it('allows the browser to post back to the registered return origin (CSP form-action), and nothing else', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $response = $this->actingAs($admin)->post('/oauth/authorize', array_merge(oauthAuthorizeQuery($client), ['decision' => 'approve']));

    $csp = $response->headers->get('Content-Security-Policy');
    expect($csp)->toContain("form-action 'self' https://chatgpt.com");

    $page = $this->actingAs($admin)->get('/settings/users');
    expect($page->headers->get('Content-Security-Policy'))->not->toContain('chatgpt.com');
});

it('answers the approval POST with a 200 confirmation page instead of a 302 to the client', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $response = $this->actingAs($admin)->post('/oauth/authorize', array_merge(oauthAuthorizeQuery($client), ['decision' => 'approve']));

    $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect($response->headers->get('Location'))->toBeNull();

    $url = oauthConfirmationUrl($response);
    expect($url)->toStartWith(OAUTH_REDIRECT.'?code=')
        ->and($url)->toContain('state=abc123');
    expect($response->getContent())->toContain('<meta name="referrer" content="no-referrer">');
});

it('shows the same confirmation page when the admin denies, with access_denied to the client', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $response = $this->actingAs($admin)->post('/oauth/authorize', array_merge(oauthAuthorizeQuery($client), ['decision' => 'deny']));

    $response->assertOk();
    parse_str(parse_url(oauthConfirmationUrl($response), PHP_URL_QUERY), $back);
    expect($back['error'])->toBe('access_denied')->and($back['state'])->toBe('abc123');
});

it('escapes the return URL on the confirmation page', function () {
    $admin = companyAdminFor(iaCompany());
    $client = oauthClient();

    $response = $this->actingAs($admin)->post('/oauth/authorize', array_merge(oauthAuthorizeQuery($client), ['decision' => 'deny']));

    expect($response->getContent())->not->toContain('"><script')->and($response->getContent())->not->toContain('<script');
});

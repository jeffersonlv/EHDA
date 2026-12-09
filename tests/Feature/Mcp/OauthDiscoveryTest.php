<?php

use App\Models\OauthClient;
use Illuminate\Support\Facades\RateLimiter;

/*
| A07: descoberta OAuth do MCP (RFC 9728, RFC 8414), desafio 401 com resource_metadata e registro DCR.
*/

beforeEach(fn () => RateLimiter::clear('oauth-register:127.0.0.1'));

it('publishes protected resource metadata pointing at the canonical /mcp and the issuer', function () {
    $body = $this->getJson('/.well-known/oauth-protected-resource')->assertOk()->json();

    expect($body['resource'])->toEndWith('/mcp')
        ->and($body['authorization_servers'])->toBe([rtrim(config('app.url'), '/')])
        ->and($body['scopes_supported'])->toContain('mcp:read', 'mcp:write');
});

it('publishes authorization server metadata with S256 PKCE and the issuer matching the resource server', function () {
    $body = $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->json();

    expect($body['issuer'])->toBe(rtrim(config('app.url'), '/'))
        ->and($body['code_challenge_methods_supported'])->toBe(['S256'])
        ->and($body['registration_endpoint'])->toEndWith('/oauth/register')
        ->and($body['authorization_response_iss_parameter_supported'])->toBeTrue()
        ->and($body['token_endpoint_auth_methods_supported'])->toBe(['none']);
});

it('answers 401 to MCP without a token with a resource_metadata challenge', function () {
    $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);

    $response->assertStatus(401);
    expect($response->headers->get('WWW-Authenticate'))
        ->toContain('Bearer resource_metadata="'.rtrim(config('app.url'), '/').'/.well-known/oauth-protected-resource"');
});

it('registers a public client by DCR and stores its redirect URIs', function () {
    $response = $this->postJson('/oauth/register', [
        'client_name' => 'ChatGPT',
        'redirect_uris' => ['https://chatgpt.com/connector_platform_oauth_redirect'],
        'token_endpoint_auth_method' => 'none',
    ])->assertCreated();

    expect($response->json('token_endpoint_auth_method'))->toBe('none')
        ->and(OauthClient::where('client_id', $response->json('client_id'))->firstOrFail()->redirect_uris)
        ->toBe(['https://chatgpt.com/connector_platform_oauth_redirect']);
});

it('accepts http only for localhost redirects and rejects other plain http or fragments', function (string $uri, bool $ok) {
    $response = $this->postJson('/oauth/register', ['client_name' => 'X', 'redirect_uris' => [$uri]]);

    $ok ? $response->assertCreated() : $response->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
})->with([
    ['http://localhost:3000/callback', true],
    ['http://127.0.0.1/cb', true],
    ['http://evil.example/cb', false],
    ['https://ok.example/cb#frag', false],
    ['javascript:alert(1)', false],
]);

it('rejects a registration without redirect_uris', function () {
    $this->postJson('/oauth/register', ['client_name' => 'X'])
        ->assertStatus(400)->assertJsonPath('error', 'invalid_client_metadata');
});

it('limits registrations per IP', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/oauth/register', ['client_name' => 'C'.$i, 'redirect_uris' => ['https://a.example/cb']])->assertCreated();
    }

    $this->postJson('/oauth/register', ['client_name' => 'Extra', 'redirect_uris' => ['https://a.example/cb']])
        ->assertStatus(429);
});

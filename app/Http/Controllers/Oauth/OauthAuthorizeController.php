<?php

namespace App\Http\Controllers\Oauth;

use App\Http\Controllers\Controller;
use App\Models\OauthClient;
use App\Services\Mcp\OauthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tela de consentimento do OAuth do MCP (A07). Só o Admin da empresa autoriza; a validação roda de novo
 * no POST, porque os campos escondidos vêm do navegador.
 */
class OauthAuthorizeController extends Controller
{
    public function show(Request $request, OauthService $oauth): Response|View|RedirectResponse
    {
        $parsed = $this->parse($request, $oauth);

        if ($parsed['error'] === 'page') {
            return response(view('oauth.error', ['message' => __('oauth.errors.bad_client')]), 400);
        }

        if ($parsed['error'] === 'redirect') {
            return $this->redirectWithError($parsed);
        }

        $user = $request->user();

        return view('oauth.authorize', [
            'client' => $parsed['client'],
            'params' => $parsed['params'],
            'company' => $user->company,
            'canIssue' => $oauth->canIssueFor($user),
            'writeRequested' => in_array('mcp:write', $parsed['params']['scopes'], true),
            'redirectHost' => parse_url($parsed['params']['redirect_uri'], PHP_URL_HOST),
        ]);
    }

    public function approve(Request $request, OauthService $oauth): Response|RedirectResponse
    {
        $parsed = $this->parse($request, $oauth);

        if ($parsed['error'] === 'page') {
            return response(view('oauth.error', ['message' => __('oauth.errors.bad_client')]), 400);
        }

        if ($parsed['error'] === 'redirect') {
            return $this->confirmationPage($this->errorUrl($parsed));
        }

        $params = $parsed['params'];

        if ($request->input('decision') !== 'approve') {
            return $this->confirmationPage($this->errorUrl(['redirect' => $params['redirect_uri'], 'state' => $params['state'], 'code' => 'access_denied']));
        }

        $user = $request->user();

        if (! $oauth->canIssueFor($user)) {
            return $this->confirmationPage($this->errorUrl(['redirect' => $params['redirect_uri'], 'state' => $params['state'], 'code' => 'access_denied']));
        }

        $ability = in_array('mcp:write', $params['scopes'], true) && $request->boolean('allow_write') ? 'write' : 'read';

        $code = $oauth->issueCode($parsed['client'], $user, [
            'redirect_uri' => $params['redirect_uri'],
            'code_challenge' => $params['code_challenge'],
            'resource' => $params['resource'],
            'ability' => $ability,
        ]);

        return $this->confirmationPage($this->withQuery($params['redirect_uri'], array_filter([
            'code' => $code,
            'state' => $params['state'],
            'iss' => OauthMetadataController::issuer(),
        ], fn ($v) => $v !== null)));
    }

    /**
     * Valida os parâmetros. Erro de cliente ou de redirect mostra uma página (não redireciona para um
     * endereço não confiável). Os demais voltam ao redirect com o código de erro OAuth.
     *
     * @return array{error: ?string, client?: OauthClient, params?: array<string, mixed>, code?: string, redirect?: string, state?: ?string}
     */
    private function parse(Request $request, OauthService $oauth): array
    {
        $client = OauthClient::query()->where('client_id', (string) $request->input('client_id'))->first();
        $redirect = (string) $request->input('redirect_uri');

        if ($client === null || ! $oauth->redirectAllowed($client, $redirect)) {
            return ['error' => 'page'];
        }

        $state = is_string($request->input('state')) ? substr($request->input('state'), 0, 512) : null;

        $fail = fn (string $code) => ['error' => 'redirect', 'code' => $code, 'redirect' => $redirect, 'state' => $state];

        $validator = Validator::make($request->all(), [
            'response_type' => ['required', 'in:code'],
            'code_challenge_method' => ['required', 'in:S256'],
            'code_challenge' => ['required', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'resource' => ['required', 'in:'.OauthMetadataController::resource()],
        ]);

        if ($validator->fails()) {
            $first = array_key_first($validator->failed());
            $code = match ($first) {
                'response_type' => 'unsupported_response_type',
                'resource' => 'invalid_target',
                default => 'invalid_request',
            };

            return $fail($code);
        }

        // O navegador aplica form-action também ao redirect final do POST: libera só a origem validada.
        $origin = $this->origin($redirect);
        if ($origin !== null) {
            $request->attributes->set('oauth_return_origins', [$origin]);
        }

        return [
            'error' => null,
            'client' => $client,
            'params' => [
                'redirect_uri' => $redirect,
                'state' => $state,
                'code_challenge' => (string) $request->input('code_challenge'),
                'resource' => (string) $request->input('resource'),
                'scopes' => $oauth->parseScopes($request->input('scope')),
            ],
        ];
    }

    private function redirectWithError(array $data): RedirectResponse
    {
        return redirect()->away($this->errorUrl($data));
    }

    private function errorUrl(array $data): string
    {
        return $this->withQuery($data['redirect'], array_filter([
            'error' => $data['code'],
            'state' => $data['state'] ?? null,
            'iss' => OauthMetadataController::issuer(),
        ], fn ($v) => $v !== null));
    }

    /**
     * Resposta de um POST (aprovar ou negar). Não é um 302 direto para o cliente: o Chrome aplica o
     * form-action também ao redirect do POST, e a origem do cliente pode ser barrada na tela. A página
     * abaixo leva o navegador ao retorno por uma navegação própria, que o form-action não restringe.
     */
    private function confirmationPage(string $url): Response
    {
        return response()
            ->view('oauth.redirect', ['url' => $url])
            ->header('Cache-Control', 'no-store');
    }

    private function origin(string $uri): ?string
    {
        $parts = parse_url($uri);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private function withQuery(string $uri, array $query): string
    {
        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($query);
    }
}

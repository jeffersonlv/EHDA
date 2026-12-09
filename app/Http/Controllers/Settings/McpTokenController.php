<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Http\Controllers\Controller;
use App\Models\McpToken;
use App\Models\User;
use App\Services\Mcp\McpAccess;
use App\Services\Mcp\McpTokenService;
use App\Services\Permissions\PermissionResolver;
use App\Services\Plans\PlanService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tela "Conectar minha IA" (A04c §3b). Só o Admin da empresa chega aqui (rota com can:manage-company).
 * O token aparece uma única vez, pela sessão (flash criptografado), nunca em URL ou log.
 */
class McpTokenController extends Controller
{
    public const CREDENTIAL_KEY = 'mcp_credential';

    public function index(Request $request): Response
    {
        $user = $request->user();
        $company = $user->company;
        $features = app(PlanService::class)->features($company);

        $credential = $this->pullCredential($request);

        $tokens = McpToken::query()
            ->where('user_id', $user->getKey())
            ->latest('id')
            ->get();

        return response()
            ->view('settings.mcp.index', [
                'features' => $features,
                'tokens' => $tokens,
                'credential' => $credential,
                'serverUrl' => route('mcp'),
                'prompts' => $this->prompts($user),
                'lifetimes' => $this->lifetimeOptions(),
                'test' => $request->session()->get('mcp_test'),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $features = app(PlanService::class)->features($user->company);

        if (! $features->mcp()) {
            return back()->with('error', __('mcp.errors.plan_without_ia'));
        }

        $days = array_map('intval', config('mcp.token_lifetimes_days'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'lifetime_days' => ['required', 'integer', Rule::in($days)],
            'allow_write' => ['nullable', 'boolean'],
        ]);

        // Escrita é opção explícita (A04c §3): padrão somente leitura.
        $ability = (bool) ($data['allow_write'] ?? false) ? 'write' : 'read';

        $expiresAt = CarbonImmutable::now('UTC')->addDays((int) $data['lifetime_days']);
        $issued = app(McpTokenService::class)->issue($user, trim($data['name']), $expiresAt, $ability);

        $request->session()->flash(self::CREDENTIAL_KEY, [
            'token' => Crypt::encryptString($issued['plain']),
            'name' => $issued['token']->name,
            'ability' => $ability,
            'expires_at' => $expiresAt->getTimestamp(),
        ]);

        return redirect()->route('settings.mcp.index');
    }

    /**
     * Botão "Testar": a mesma regra de acesso do MCP, sem gravar nada. O token vem no corpo da requisição.
     */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:200']]);

        $access = app(McpAccess::class)->authenticate($data['token'], CarbonImmutable::now('UTC'));

        if ($access['ok'] === false) {
            return redirect()->route('settings.mcp.index')->with('mcp_test', [
                'ok' => false,
                'message' => __('mcp.causes.'.$access['cause']),
            ]);
        }

        $plan = app(PlanService::class)->features($access['company'])->label();

        return redirect()->route('settings.mcp.index')->with('mcp_test', [
            'ok' => true,
            'message' => __('mcp.test.ok', ['company' => $access['company']->name, 'plan' => $plan]),
        ]);
    }

    public function revoke(Request $request, McpToken $token): RedirectResponse
    {
        // Só o próprio usuário revoga o próprio token. Outro token da empresa responde 404.
        abort_unless($token->user_id === $request->user()->getKey(), 404);

        app(McpTokenService::class)->revoke($token, $request->user());

        return redirect()->route('settings.mcp.index')->with('status', __('mcp.revoked'));
    }

    /** @return array{token: string, name: string, expires_at: int}|null */
    private function pullCredential(Request $request): ?array
    {
        $credential = $request->session()->get(self::CREDENTIAL_KEY);

        if (! is_array($credential) || ! isset($credential['token'])) {
            return null;
        }

        try {
            $credential['token'] = Crypt::decryptString($credential['token']);
        } catch (DecryptException) {
            return null;
        }

        return $credential;
    }

    /** Exemplos que o próprio usuário consegue usar (A04c §3b): sem permissão, o exemplo some. */
    private function prompts(User $user): array
    {
        $resolver = app(PermissionResolver::class);
        $groups = [];

        foreach (config('mcp-prompts.groups') as $group => $examples) {
            $allowed = array_values(array_filter($examples, function (array $example) use ($user, $resolver) {
                if ($example['needs'] === '') {
                    return true;
                }

                [$module, $action] = explode('.', $example['needs'], 2);

                return $resolver->allows($user, Module::from($module), PermissionAction::from($action));
            }));

            if ($allowed !== []) {
                $groups[$group] = array_column($allowed, 'text');
            }
        }

        return $groups;
    }

    /** @return array<int, string> dias => rótulo */
    private function lifetimeOptions(): array
    {
        $labels = [];

        foreach (config('mcp.token_lifetimes_days') as $days) {
            $labels[(int) $days] = __('mcp.lifetimes.'.$days);
        }

        return $labels;
    }
}

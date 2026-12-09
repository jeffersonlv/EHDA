<?php

namespace App\Services\Support;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Services\Mcp\McpAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Acesso de suporte ("Acessar como", ADR-0016). A identidade do administrador da plataforma fica só
 * na sessão do servidor (chave abaixo); nada vem do request. Sessão regenerada ao entrar e ao sair,
 * sem "manter conectado", validade de 60 minutos, início e fim auditados com IP.
 */
class Impersonation
{
    public const KEY = 'support_impersonation';

    public const MINUTES = 60;

    /**
     * @return array{admin_id: int, user_id: int, company_id: int, started_at: int}|null
     */
    public static function state(?Request $request = null): ?array
    {
        $request ??= app()->bound('request') ? request() : null;

        if ($request === null || ! $request->hasSession()) {
            return null;
        }

        $state = $request->session()->get(self::KEY);

        return is_array($state) && isset($state['admin_id'], $state['user_id'], $state['company_id'], $state['started_at']) ? $state : null;
    }

    /**
     * Id do admin da plataforma quando $user é o usuário acessado nesta sessão (para meta.impersonated_by).
     */
    public static function adminIdFor(?User $user): ?int
    {
        $state = self::state();

        return $state !== null && $user !== null && (int) $user->getKey() === (int) $state['user_id'] ? (int) $state['admin_id'] : null;
    }

    public static function expiresAt(array $state): int
    {
        return $state['started_at'] + self::MINUTES * 60;
    }

    public static function expired(array $state): bool
    {
        return now()->getTimestamp() >= self::expiresAt($state);
    }

    /**
     * Regras de quem pode ser acessado: ativo, de empresa ativa, nunca admin da plataforma, sem encadear.
     */
    public function refusal(Request $request, User $admin, User $target, Company $company): ?string
    {
        return match (true) {
            self::state($request) !== null => 'support.errors.nested',
            ! $admin->isPlatformAdmin() || ! $admin->canSignIn() => 'support.errors.not_allowed',
            $target->isPlatformAdmin() || (int) $target->company_id !== (int) $company->getKey() => 'support.errors.not_allowed',
            ! $company->isActive() => 'support.errors.company_suspended',
            ! $target->active => 'support.errors.user_inactive',
            default => null,
        };
    }

    public function start(Request $request, User $admin, User $target): void
    {
        AuditLog::record('support.impersonation.started', $target, ['admin_id' => $admin->getKey(), 'target_user_id' => $target->getKey()], $admin);

        // Sem "manter conectado" (remember = false); a sessão é trocada ao entrar (fixação de sessão).
        Auth::guard('web')->login($target, false);
        $request->session()->regenerate();
        $request->session()->put(self::KEY, [
            'admin_id' => $admin->getKey(),
            'user_id' => $target->getKey(),
            'company_id' => $target->company_id,
            'started_at' => now()->getTimestamp(),
        ]);

        // A04c §3 item 6: enquanto dura o acesso de suporte, os tokens MCP do usuário acessado não funcionam.
        Cache::put(McpAccess::supportKey((int) $target->getKey()), true, now()->addMinutes(self::MINUTES));
    }

    /**
     * Encerra o acesso e devolve a sessão ao admin da plataforma (nova sessão). Sem admin válido, sai de vez.
     */
    public function end(Request $request, string $reason, bool $restoreAdmin = true): ?User
    {
        $state = self::state($request);

        if ($state === null) {
            return null;
        }

        $target = User::query()->find($state['user_id']);
        $admin = User::query()->whereKey($state['admin_id'])->where('is_platform_admin', true)->first();
        $valid = $admin !== null && $admin->canSignIn();

        if ($target !== null) {
            AuditLog::record('support.impersonation.ended', $target, ['admin_id' => $state['admin_id'], 'target_user_id' => $state['user_id'], 'reason' => $reason], $admin);
        }

        $request->session()->forget(self::KEY);
        Cache::forget(McpAccess::supportKey((int) $state['user_id']));

        if (! $valid || ! $restoreAdmin) {
            // REV9-02: sem girar o remember_token do usuário acessado.
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return null;
        }

        Auth::guard('web')->login($admin, false);
        $request->session()->regenerate();

        return $admin;
    }
}

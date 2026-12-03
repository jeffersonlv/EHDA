<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Services\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Primeiro acesso com senha provisória (M6b, 5.3): enquanto a senha não for trocada, só
 * "Minha senha" e o logout respondem. Provisória vencida encerra a sessão.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Acesso de suporte (ADR-0016): a troca de senha é do dono da conta e está bloqueada; o suporte só observa.
        if ($user === null || ! $user->must_change_password || Impersonation::state($request) !== null) {
            return $next($request);
        }

        if ($user->temporaryPasswordExpired()) {
            AuditLog::record('auth.temporary_password_expired', user: $user);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', __('auth.temporary_expired'));
        }

        if ($request->routeIs('password.change', 'password.change.update', 'logout')) {
            return $next($request);
        }

        return redirect()->route('password.change');
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Encerra a sessão de quem foi desativado (ou teve a empresa suspensa/removida)
 * enquanto estava logado. Mensagem genérica no login; evento auditado.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->canSignIn()) {
            return $next($request);
        }

        AuditLog::record('auth.inactive_session_ended', user: $user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', __('app.inactive_session'));
    }
}

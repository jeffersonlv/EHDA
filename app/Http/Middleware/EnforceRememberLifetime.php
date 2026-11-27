<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEC-02: o limite de 30 dias do "Manter conectado" vale no servidor, não só na
 * validade do cookie. Login pelo cookie com token sem data de emissão ou emitido
 * há mais de ehda.remember_days dias encerra a sessão (o logout troca o token).
 */
class EnforceRememberLifetime
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $guard = Auth::guard('web');

        if ($user === null || ! $guard->viaRemember()) {
            return $next($request);
        }

        $issuedAt = $user->remember_issued_at;

        if ($issuedAt !== null && $issuedAt->greaterThan(now()->subDays((int) config('ehda.remember_days')))) {
            return $next($request);
        }

        AuditLog::record('auth.remember_expired', user: $user);

        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

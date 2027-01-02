<?php

namespace App\Services\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Fim do login, comum a quem entra só com a senha e a quem passa pelo código (ADR-0029).
 */
class CompleteLogin
{
    /**
     * @return string caminho para onde o usuário vai
     */
    public function handle(Request $request, User $user, bool $remember): string
    {
        // Nova sessão a cada login (fixação de sessão, OWASP A07).
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        AuditLog::record('auth.login', meta: $remember ? ['remember' => true] : []);

        return $this->destinationFor($request, $user);
    }

    /**
     * QA-02: a página pedida antes do login só é usada se for da área deste usuário
     * (admin da plataforma: /admin; usuário de empresa: fora de /admin) e do próprio
     * site; senão vai para a home dele. Só caminho + query (nunca outro host).
     */
    private function destinationFor(Request $request, User $user): string
    {
        if ($user->must_change_password) {
            return route('password.change', absolute: false);
        }

        $home = $user->homeRoute();
        $intended = $request->session()->pull('url.intended');

        if (! is_string($intended) || $intended === '') {
            return $home;
        }

        $parts = parse_url($intended);
        $host = $parts['host'] ?? null;

        if ($parts === false || ($host !== null && $host !== $request->getHost())) {
            return $home;
        }

        $path = '/'.ltrim($parts['path'] ?? '/', '/');
        $inAdmin = $path === '/admin' || str_starts_with($path, '/admin/');

        if ($user->isPlatformAdmin() !== $inAdmin) {
            return $home;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}

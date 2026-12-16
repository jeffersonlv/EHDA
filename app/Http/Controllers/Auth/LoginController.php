<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Nova sessão a cada login (fixação de sessão, OWASP A07).
        $request->session()->regenerate();

        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        AuditLog::record('auth.login', meta: $request->boolean('remember') ? ['remember' => true] : []);

        return redirect($this->destinationFor($request, $user));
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

    public function destroy(Request $request, Impersonation $impersonation): RedirectResponse
    {
        // REV9-02: sair durante o acesso de suporte encerra o acesso (auditado) e a sessão toda.
        if (Impersonation::state($request) !== null) {
            $impersonation->end($request, 'logout', false);

            return redirect()->route('login');
        }

        AuditLog::record('auth.logout');

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

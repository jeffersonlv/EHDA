<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use App\Services\Auth\CompleteLogin;
use App\Services\Support\Impersonation;
use App\Services\TwoFactor\PendingLogin;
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

    public function store(LoginRequest $request, PendingLogin $pending, CompleteLogin $login): RedirectResponse
    {
        $awaitingCode = $request->authenticate();

        // ADR-0029: senha certa, mas o usuário ativou o login em duas etapas. Ainda não está logado.
        if ($awaitingCode !== null) {
            $pending->store($request, $awaitingCode);

            return redirect()->route('two-factor.challenge');
        }

        return redirect($login->handle($request, $request->user(), $request->boolean('remember')));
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

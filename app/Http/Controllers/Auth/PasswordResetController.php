<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\PasswordManager;
use App\Services\SessionTerminator;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(ForgotPasswordRequest $request): RedirectResponse
    {
        Password::sendResetLink(['email' => $request->email()]);

        // Mesma resposta exista ou não o e-mail (evita enumeração). O pedido não é auditado
        // com o e-mail em claro.
        return back()->with('status', __('passwords.sent'));
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function update(ResetPasswordRequest $request, SessionTerminator $sessions, PasswordManager $passwords): RedirectResponse
    {
        $status = Password::reset(
            $request->credentials(),
            function (User $user, string $password) use ($sessions, $passwords) {
                // Também limpa a troca obrigatória (M6b, 5.3, item 6).
                $passwords->clearTemporary($user, $password);

                // Senha trocada => derruba as sessões abertas desse usuário em outros aparelhos.
                $sessions->terminateAll($user);

                event(new PasswordReset($user));

                AuditLog::record('auth.password_reset', $user, user: $user);
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', __($status));
        }

        // QA-01/SEC-01: e-mail inexistente, token inválido ou vencido recebem a mesma
        // mensagem (o broker já aplica o mesmo timebox de auth.timebox_duration nos dois
        // casos). O motivo real vai só para o log de segurança, sem o e-mail em claro.
        Log::channel('security')->info('Redefinição de senha recusada', [
            'reason' => $status,
            'ip' => $request->ip(),
        ]);

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => __(Password::INVALID_TOKEN)]);
    }
}

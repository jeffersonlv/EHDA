<?php

namespace App\Http\Requests\Auth;

use App\Models\AuditLog;
use App\Models\TwoFactorCredential;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Tenta autenticar com throttle por e-mail + IP (OWASP A07).
     *
     * E-mail inexistente, senha errada, usuário inativo e empresa suspensa recebem a
     * mesma mensagem (auth.failed); o motivo fica só na auditoria.
     *
     * @return User|null quem acertou a senha mas ainda deve o código (ADR-0029); nulo se já entrou
     *
     * @throws ValidationException
     */
    public function authenticate(): ?User
    {
        $this->ensureIsNotRateLimited();

        $blocked = null;
        $awaitingCode = null;

        $authenticated = Auth::attemptWhen(
            ['email' => $this->email(), 'password' => (string) $this->input('password')],
            function (User $user) use (&$blocked, &$awaitingCode) {
                if (! $user->active) {
                    $blocked = 'inactive';
                } elseif (! $user->canSignIn()) {
                    $blocked = 'company_suspended';
                } elseif ($user->temporaryPasswordExpired()) {
                    // Só quem acertou a senha chega aqui: o aviso específico não permite enumerar e-mails.
                    $blocked = 'temporary_expired';
                }

                if ($blocked === null && TwoFactorCredential::activeFor($user) !== null) {
                    $awaitingCode = $user;
                }

                $enters = $blocked === null && $awaitingCode === null;

                if ($enters && $this->boolean('remember')) {
                    $user->renewRememberToken();
                }

                return $enters;
            },
            $this->boolean('remember'),
        );

        if (! $authenticated && $awaitingCode === null) {
            RateLimiter::hit($this->throttleKey(), 60);

            AuditLog::record('auth.login_failed', meta: array_filter([
                'email_hash' => hash('sha256', $this->email()),
                'reason' => $blocked,
            ]));

            throw ValidationException::withMessages([
                'email' => $blocked === 'temporary_expired' ? __('auth.temporary_expired') : __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        return $awaitingCode;
    }

    /**
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), (int) config('ehda.rate_limits.login_attempts'))) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate($this->email().'|'.$this->ip());
    }

    private function email(): string
    {
        return mb_strtolower(trim((string) $this->input('email')));
    }
}

<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Senha provisória mostrada uma única vez (M6b, 5.3): vai na sessão como flash (vive só até a
 * próxima requisição), criptografada, e nunca em URL, log ou auditoria.
 */
final class OneTimeCredential
{
    public static function flash(Request $request, string $email, #[\SensitiveParameter] string $password, CarbonInterface $expiresAt, string $backRoute): void
    {
        $request->session()->flash('credential', [
            'email' => $email,
            'password' => Crypt::encryptString($password),
            'expires_at' => $expiresAt->getTimestamp(),
            'back' => $backRoute,
        ]);
    }

    /**
     * @return array{email: string, password: string, expires_at: int, back: string}|null
     */
    public static function pull(Request $request): ?array
    {
        $credential = $request->session()->get('credential');

        if (! is_array($credential) || ! isset($credential['password'])) {
            return null;
        }

        try {
            $credential['password'] = Crypt::decryptString($credential['password']);
        } catch (DecryptException) {
            return null;
        }

        return $credential;
    }
}

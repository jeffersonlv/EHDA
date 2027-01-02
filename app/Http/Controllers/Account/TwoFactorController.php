<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\TwoFactorCredential;
use App\Services\AuditLogger;
use App\Services\TwoFactor\QrCode;
use App\Services\TwoFactor\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;

/**
 * Login em duas etapas (ADR-0029): cada usuário ativa, troca os códigos de reserva e desativa o próprio.
 * Opcional; vale para qualquer usuário logado, inclusive o admin da plataforma.
 */
class TwoFactorController extends Controller
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request, QrCode $qr): Response
    {
        $pending = TwoFactorCredential::pendingFor($request->user());
        $url = $pending !== null ? $qr->url($request->user(), $pending) : null;
        $newCodes = $request->session()->get('two_factor_codes');

        return response()
            ->view('account.two-factor.show', [
                'active' => TwoFactorCredential::activeFor($request->user()),
                'pending' => $pending,
                'url' => $url,
                'image' => $url !== null ? $qr->image($url) : null,
                'newCodes' => $newCodes !== null ? Crypt::decrypt($newCodes) : [],
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        $this->twoFactor->start($request->user());

        return redirect()->route('account.two-factor.show');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        if (TwoFactorCredential::pendingFor($request->user()) === null) {
            return redirect()->route('account.two-factor.show')->with('error', __('two_factor.qr_expired'));
        }

        $codes = $this->twoFactor->confirm($request->user(), (string) $request->input('code'), $request->session()->getId());

        if ($codes === null) {
            return redirect()->route('account.two-factor.show')->withErrors(['code' => __('two_factor.check_clock')]);
        }

        $this->audit->log('users.two_factor_enabled', $request->user());

        return $this->showCodes($codes, __('two_factor.enabled'));
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);
        $active = TwoFactorCredential::activeFor($request->user());

        if ($active === null) {
            return redirect()->route('account.two-factor.show');
        }

        $this->audit->log('users.two_factor_codes_renewed', $request->user());

        return $this->showCodes($this->twoFactor->newRecoveryCodes($active), __('two_factor.codes_renewed'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->confirmPassword($request);

        if ($this->twoFactor->disable($request->user())) {
            $this->audit->log('users.two_factor_disabled', $request->user());
        }

        return redirect()->route('account.two-factor.show')->with('status', __('two_factor.disabled'));
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(
            ['current_password' => ['required', 'string', 'max:200', 'current_password']],
            ['current_password.current_password' => __('auth.password')],
        );
    }

    /**
     * @param  list<string>  $codes  cifrados porque a sessão fica gravada no servidor
     */
    private function showCodes(array $codes, string $message): RedirectResponse
    {
        return redirect()->route('account.two-factor.show')
            ->with('two_factor_codes', Crypt::encrypt($codes))
            ->with('status', $message);
    }
}

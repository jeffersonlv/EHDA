<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Auth\CompleteLogin;
use App\Services\TwoFactor\PendingLogin;
use App\Services\TwoFactor\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Segunda etapa do login (ADR-0029), depois da senha certa. Até aqui ninguém está logado.
 */
class TwoFactorChallengeController extends Controller
{
    public function __construct(private readonly PendingLogin $pending) {}

    public function create(Request $request): View|RedirectResponse
    {
        return $this->pending->user($request) !== null
            ? view('auth.two-factor-challenge', ['recovery' => $request->boolean('recovery')])
            : redirect()->route('login');
    }

    public function store(Request $request, TwoFactorService $twoFactor, CompleteLogin $login): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $user = $this->pending->user($request);

        if ($user === null) {
            return redirect()->route('login')->with('error', __('two_factor.expired'));
        }

        if (! $this->pending->canTry($user)) {
            return back()->withErrors(['code' => __('two_factor.too_many')]);
        }

        if (! $twoFactor->accepts($user, (string) $request->input('code'))) {
            AuditLog::record('auth.two_factor_failed', $user, user: $user);

            return back()->withErrors(['code' => __('two_factor.invalid_code')]);
        }

        $remember = $this->pending->remember($request);
        $this->pending->finish($request, $user);

        if ($remember) {
            $user->renewRememberToken();
        }

        Auth::guard('web')->login($user, $remember);

        return redirect($login->handle($request, $user, $remember));
    }
}

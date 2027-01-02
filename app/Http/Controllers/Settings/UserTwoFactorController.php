<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactor\TwoFactorReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * O Admin da empresa retira o segundo fator de quem perdeu o acesso ao código (ADR-0029).
 */
class UserTwoFactorController extends Controller
{
    public function destroy(Request $request, User $user, TwoFactorReset $reset): RedirectResponse
    {
        $this->authorize('update', $user);

        // O próprio código só sai pela tela dele, que pede a senha.
        if ($user->is($request->user())) {
            return back()->with('error', __('two_factor.cannot_reset_self'));
        }

        $reset->handle($user);

        return back()->with('status', __('two_factor.reset_done', ['name' => $user->name]));
    }
}

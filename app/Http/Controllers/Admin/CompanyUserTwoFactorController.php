<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\TwoFactor\TwoFactorReset;
use Illuminate\Http\RedirectResponse;

/**
 * O admin da plataforma retira o segundo fator de um usuário de qualquer empresa (ADR-0029 e ADR-0016).
 */
class CompanyUserTwoFactorController extends Controller
{
    public function destroy(Company $company, User $user, TwoFactorReset $reset): RedirectResponse
    {
        $reset->handle($user);

        return back()->with('status', __('two_factor.reset_done', ['name' => $user->name]));
    }
}

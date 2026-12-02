<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Services\Auth\PasswordManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Minha senha (M6b, 5.3): troca obrigatória no primeiro acesso e troca voluntária. Vale para qualquer usuário logado.
 */
class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.password', ['forced' => (bool) $request->user()->must_change_password]);
    }

    public function update(ChangePasswordRequest $request, PasswordManager $passwords): RedirectResponse
    {
        $user = $request->user();

        $passwords->change($user, $request->validated('password'), $request->session()->getId());

        // Novo id de sessão (a antiga é descartada) depois de encerrar as outras.
        $request->session()->regenerate(true);

        return redirect($user->homeRoute())->with('status', __('settings.password.flash.changed'));
    }
}

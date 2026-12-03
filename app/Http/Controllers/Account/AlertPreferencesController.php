<?php

namespace App\Http\Controllers\Account;

use App\Enums\DigestType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\AlertPreferencesRequest;
use App\Services\Digest\DigestPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Alertas por e-mail (A03b): preferência do PRÓPRIO usuário, na área "Minha conta". Sem recurso de URL: nunca
 * há como editar a de outra pessoa.
 */
class AlertPreferencesController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('account.alerts', [
            'user' => $user,
            'types' => DigestType::visibleFor($user),
        ]);
    }

    public function update(AlertPreferencesRequest $request, DigestPreferences $preferences): RedirectResponse
    {
        $preferences->update($request->user(), $request->boolean('enabled'), $request->types());

        return redirect()->route('account.alerts.edit')->with('status', __('digest.preferences.saved'));
    }
}

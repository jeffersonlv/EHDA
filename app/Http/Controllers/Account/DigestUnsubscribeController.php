<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Digest\DigestPreferences;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cancelar o resumo diário pelo link do e-mail (A03b, REV12-03). Rotas assinadas, sem login. O GET só mostra a confirmação
 * (nada muda); o POST desliga o resumo só do usuário do link ({user} é o UUID da URL assinada, nunca um model resolvido).
 * A resposta é a mesma exista o usuário ou não.
 */
class DigestUnsubscribeController extends Controller
{
    public function show(Request $request, string $user): View
    {
        return view('account.digest-confirm', ['action' => $request->fullUrl()]);
    }

    public function store(string $user, DigestPreferences $preferences): View
    {
        $preferences->unsubscribe($user);

        return view('account.digest-unsubscribed');
    }
}

<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Digest\DigestPreferences;
use Illuminate\View\View;

/**
 * Link "deixar de receber" do e-mail (A03b). Rota assinada, sem login: desliga o resumo só do usuário do link
 * (o {user} é o UUID da URL assinada, nunca um model resolvido). A resposta é a mesma exista o usuário ou não.
 */
class DigestUnsubscribeController extends Controller
{
    public function __invoke(string $user, DigestPreferences $preferences): View
    {
        $preferences->unsubscribe($user);

        return view('account.digest-unsubscribed');
    }
}

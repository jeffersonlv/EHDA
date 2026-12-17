<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\PushSubscriptionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Avisos de Web Push (ADR-0021): liga e desliga o aviso no navegador do PRÓPRIO usuário logado.
 * A inscrição é sempre gravada na conta da sessão; o endpoint nunca vem como identificador de outra conta.
 */
class PushSubscriptionController extends Controller
{
    public function store(PushSubscriptionRequest $request): Response
    {
        $data = $request->validated();

        $request->user()->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
        );

        return response()->noContent();
    }

    public function destroy(Request $request): Response|JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'starts_with:https://', 'max:1024']]);

        // deletePushSubscription age só sobre as inscrições do usuário logado (relação pushSubscriptions).
        $request->user()->deletePushSubscription($data['endpoint']);

        return response()->noContent();
    }
}

<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\PushSubscriptionRequest;
use App\Notifications\PushTestNotification;
use App\Services\Push\TenderSessionReminder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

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

    /**
     * Teste na hora: manda um aviso de Web Push para as inscrições do próprio usuário, sem esperar um edital.
     */
    public function test(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! TenderSessionReminder::enabled()) {
            return back()->with('error', __('push.optin.not_configured'));
        }

        if (! $user->pushSubscriptions()->exists()) {
            return back()->with('error', __('push.optin.test_none'));
        }

        try {
            $user->notifyNow(new PushTestNotification);
        } catch (Throwable $e) {
            Log::warning('Aviso de teste de Web Push falhou', ['user_id' => $user->getKey(), 'error' => class_basename($e)]);

            return back()->with('error', __('push.optin.test_failed'));
        }

        return back()->with('status', __('push.optin.test_sent'));
    }
}

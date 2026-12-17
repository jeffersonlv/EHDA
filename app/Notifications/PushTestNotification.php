<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Aviso de teste disparado na hora pelo próprio usuário (ADR-0021). Não passa pela fila: o resultado aparece na tela.
 */
class PushTestNotification extends Notification
{
    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title(__('push.test.title'))
            ->body(__('push.test.body'))
            ->icon('/apple-touch-icon.png')
            ->tag('ehda-push-test')
            ->data(['url' => route('account.alerts.edit', absolute: false)]);
    }
}

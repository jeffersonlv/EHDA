<?php

namespace App\Notifications;

use App\Models\Tender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Aviso de Web Push: a sessão do edital começa em breve (ADR-0021). Vai pela fila (cron), nunca no pedido.
 */
class TenderSessionSoon extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Tender $tender, private readonly string $sessionLabel) {}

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
            ->title(__('push.session_soon.title'))
            ->body(__('push.session_soon.body', ['number' => $this->tender->number, 'when' => $this->sessionLabel]))
            ->icon('/apple-touch-icon.png')
            ->tag('tender-'.$this->tender->uuid)
            ->data(['url' => route('tenders.show', $this->tender, absolute: false)]);
    }
}

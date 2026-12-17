<?php

namespace App\Console\Commands;

use App\Services\Push\TenderSessionReminder;
use Illuminate\Console\Command;

/**
 * Enfileira o aviso de Web Push de sessões próximas (ADR-0021). Roda a cada minuto pelo cron; ver TenderSessionReminder.
 */
class SendTenderReminders extends Command
{
    protected $signature = 'ehda:send-tender-reminders';

    protected $description = 'Enfileira o aviso de Web Push para editais com sessão próxima (idempotente)';

    public function handle(TenderSessionReminder $reminder): int
    {
        if (! TenderSessionReminder::enabled()) {
            $this->components->info('Chaves VAPID ausentes: nenhum aviso foi enfileirado.');

            return self::SUCCESS;
        }

        $count = $reminder->dispatchDue();

        if ($count > 0) {
            $this->components->info("{$count} aviso(s) de sessão enfileirado(s).");
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Digest\DigestScheduler;
use Illuminate\Console\Command;

/**
 * Enfileira o resumo diário por e-mail (A03b). Roda a cada minuto pelo cron; ver DigestScheduler.
 */
class SendDigests extends Command
{
    protected $signature = 'ehda:send-digests';

    protected $description = 'Enfileira o resumo diário por e-mail de quem está na hora local do resumo (idempotente)';

    public function handle(DigestScheduler $scheduler): int
    {
        if (! DigestScheduler::mailerReady()) {
            $this->components->info('MAIL_MAILER=log: nenhum resumo foi enfileirado.');

            return self::SUCCESS;
        }

        $count = $scheduler->dispatchDue();

        if ($count > 0) {
            $this->components->info("{$count} resumo(s) enfileirado(s).");
        }

        return self::SUCCESS;
    }
}

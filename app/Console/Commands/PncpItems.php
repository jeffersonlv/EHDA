<?php

namespace App\Console\Commands;

use App\Services\Pncp\PncpSyncRunner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Coleta os itens das licitações abertas do PNCP (ADR-0023). Roda por um cron próprio a cada minuto,
 * separado de ehda:pncp-sync, para não esperar a carga das listas terminar.
 */
class PncpItems extends Command
{
    protected $signature = 'ehda:pncp-items';

    protected $description = 'Coleta os itens das licitações abertas do PNCP para o banco pncp (limite de 50 s por execução).';

    public function handle(PncpSyncRunner $runner): int
    {
        if (! config('pncp.enabled')) {
            $this->components->info('Coleta do PNCP desligada (PNCP_SYNC_ENABLED=false).');

            return self::SUCCESS;
        }

        $deadline = CarbonImmutable::now()->addSeconds((int) config('pncp.run_seconds', 50));
        $result = $runner->runItems($deadline);

        $this->line(sprintf(
            'status=%s chamadas=%d gravados=%d erros=%d 429=%d %s',
            $result['status'],
            $result['calls'],
            $result['stored'],
            $result['errors'],
            $result['rate_limited'],
            $result['message'] ?? '',
        ));

        return $result['status'] === 'error' ? self::FAILURE : self::SUCCESS;
    }
}

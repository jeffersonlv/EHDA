<?php

namespace App\Services\Pncp;

use Illuminate\Support\Facades\DB;

/**
 * Espaço ocupado pelo banco "pncp" (plano compartilhado de 3 GB). Alerta em 90%; para a coleta de itens
 * e arquivos em 2,9 GB (ADR-0023).
 */
class PncpSpaceGuard
{
    public function usedMb(): float
    {
        $connection = DB::connection('pncp');

        if ($connection->getDriverName() !== 'mysql') {
            return 0.0;
        }

        $bytes = $connection->selectOne(
            'select coalesce(sum(data_length + index_length), 0) as bytes from information_schema.tables where table_schema = database()'
        )->bytes;

        return round(((int) $bytes) / 1048576, 1);
    }

    public function stopsCollection(): bool
    {
        return $this->usedMb() >= (int) config('pncp.space_limit_mb');
    }

    public function alertAtPercent(): bool
    {
        $threshold = (int) config('pncp.space_limit_mb') * (int) config('pncp.space_alert_percent') / 100;

        return $this->usedMb() >= $threshold;
    }
}

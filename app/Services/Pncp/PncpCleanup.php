<?php

namespace App\Services\Pncp;

use App\Models\Pncp\PublicNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Apaga licitações encerradas há mais de 30 dias, só no banco "pncp". Nunca altera editais já importados,
 * que ficam no banco principal (ADR-0023).
 */
class PncpCleanup
{
    public function run(CarbonImmutable $now): int
    {
        $cutoff = $now->subDays((int) config('pncp.retention_days_after_close', 30));

        return DB::connection('pncp')->transaction(function () use ($cutoff) {
            $ids = PublicNotice::query()->where('proposals_close_at', '<', $cutoff)->pluck('id');

            if ($ids->isEmpty()) {
                return 0;
            }

            // Filhas primeiro: o cascade do MySQL não depende de a chave estar ativa.
            DB::connection('pncp')->table('public_notice_items')->whereIn('public_notice_id', $ids)->delete();
            DB::connection('pncp')->table('public_notice_files')->whereIn('public_notice_id', $ids)->delete();

            return PublicNotice::query()->whereIn('id', $ids)->delete();
        });
    }
}

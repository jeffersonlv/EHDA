<?php

namespace App\Console\Commands;

use App\Models\Pncp\PublicNotice;
use App\Services\Pncp\PncpClient;
use App\Services\Pncp\PncpException;
use App\Services\Pncp\PncpRecordMapper;
use Illuminate\Console\Command;

/**
 * Preenche esfera e poder do órgão nas licitações abertas que foram coletadas antes dessa coluna existir.
 * Só toca em licitações abertas, para não gastar chamadas no PNCP com o histórico.
 */
class PncpRefreshOrgans extends Command
{
    protected $signature = 'ehda:pncp-refresh-organs';

    protected $description = 'Preenche esfera e poder do órgão nas licitações abertas do PNCP que ainda não têm.';

    public function handle(PncpClient $client): int
    {
        $notices = PublicNotice::query()
            ->where('is_valid', true)
            ->where('proposals_close_at', '>', now())
            ->whereNull('org_sphere')
            ->orderBy('proposals_close_at')
            ->get();

        $updated = 0;
        $errors = 0;

        foreach ($notices as $notice) {
            try {
                $detail = $client->get("/api/consulta/v1/orgaos/{$notice->org_cnpj}/compras/{$notice->year}/{$notice->sequence}");
            } catch (PncpException) {
                $errors++;

                continue;
            }

            $sphere = PncpRecordMapper::SPHERES[$detail['orgaoEntidade']['esferaId'] ?? ''] ?? null;
            $power = PncpRecordMapper::POWERS[$detail['orgaoEntidade']['poderId'] ?? ''] ?? null;

            if ($sphere === null && $power === null) {
                continue;
            }

            $notice->forceFill(['org_sphere' => $sphere, 'org_power' => $power])->save();
            $updated++;

            usleep((int) (config('pncp.http.min_interval_seconds', 5) * 1_000_000));
        }

        $this->components->info("Licitações abertas verificadas: {$notices->count()}. Atualizadas: {$updated}. Erros: {$errors}.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Services\Pncp;

use App\Models\Pncp\PncpSyncCursor;
use App\Models\Pncp\PncpSyncRun;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeItemDelayReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dados do painel de status da coleta do PNCP (/admin). Só leitura; o controller não acessa o banco direto.
 */
class PncpStatusReport
{
    public function __construct(private readonly PncpSpaceGuard $space) {}

    /**
     * @return array<string, mixed>
     */
    public function build(?Carbon $now = null): array
    {
        $now ??= now();
        $limit = (int) config('pncp.space_limit_mb');
        $used = $this->space->usedMb();
        $connection = DB::connection('pncp');

        return [
            'enabled' => (bool) config('pncp.enabled'),
            'space' => [
                'used' => $used,
                'limit' => $limit,
                'percent' => $limit > 0 ? round($used / $limit * 100, 1) : 0,
                'alert' => $this->space->alertAtPercent(),
                'stop' => $this->space->stopsCollection(),
            ],
            'counts' => [
                'notices' => PublicNotice::query()->count(),
                'open' => PublicNotice::query()->where('is_valid', true)->where('proposals_close_at', '>=', $now)->count(),
                'items' => $connection->table('public_notice_items')->count(),
                'files' => $connection->table('public_notice_files')->count(),
                'added_24h' => PublicNotice::query()->where('created_at', '>=', $now->copy()->subDay())->count(),
                'updated_24h' => PublicNotice::query()->where('updated_at', '>=', $now->copy()->subDay())->count(),
                'items_pending' => PublicNotice::query()->whereNull('items_collected_at')->count(),
                'files_pending' => PublicNotice::query()->whereNull('files_collected_at')->count(),
            ],
            'lock' => $connection->table('pncp_sync_locks')->where('expires_at', '>', $now)->first(),
            'cursors' => PncpSyncCursor::query()->orderBy('key')->get(),
            'runs' => PncpSyncRun::query()->latest('started_at')->limit(20)->get(),
            'recent' => PublicNotice::query()->withCount(['items', 'files'])->latest('pncp_updated_at')->limit(20)->get(),
            'lastRun' => PncpSyncRun::query()->where('status', 'ok')->latest('finished_at')->first(),
            'delays' => PublicNoticeItemDelayReport::query()->with('notice:id,uuid,object,org_name,pncp_url')->latest('reported_at')->limit(50)->get(),
        ];
    }
}

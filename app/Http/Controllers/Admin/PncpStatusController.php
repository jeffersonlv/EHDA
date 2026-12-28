<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pncp\PncpSyncCursor;
use App\Models\Pncp\PncpSyncRun;
use App\Models\Pncp\PublicNotice;
use App\Services\Pncp\PncpSpaceGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Painel de status da coleta do PNCP (ADR-0023): só o admin da plataforma. Somente leitura.
 */
class PncpStatusController extends Controller
{
    public function index(PncpSpaceGuard $space): View
    {
        $now = now();
        $limit = (int) config('pncp.space_limit_mb');
        $used = $space->usedMb();

        $notices = PublicNotice::query();

        return view('admin.pncp.index', [
            'enabled' => (bool) config('pncp.enabled'),
            'space' => [
                'used' => $used,
                'limit' => $limit,
                'percent' => $limit > 0 ? round($used / $limit * 100, 1) : 0,
                'alert' => $space->alertAtPercent(),
                'stop' => $space->stopsCollection(),
            ],
            'counts' => [
                'notices' => (clone $notices)->count(),
                'open' => (clone $notices)->where('is_valid', true)->where('proposals_close_at', '>=', $now)->count(),
                'items' => DB::connection('pncp')->table('public_notice_items')->count(),
                'files' => DB::connection('pncp')->table('public_notice_files')->count(),
                'added_24h' => (clone $notices)->where('created_at', '>=', $now->copy()->subDay())->count(),
                'updated_24h' => (clone $notices)->where('updated_at', '>=', $now->copy()->subDay())->count(),
                'items_pending' => (clone $notices)->whereNull('items_collected_at')->count(),
                'files_pending' => (clone $notices)->whereNull('files_collected_at')->count(),
            ],
            'lock' => DB::connection('pncp')->table('pncp_sync_locks')->where('expires_at', '>', $now)->first(),
            'cursors' => PncpSyncCursor::query()->orderBy('key')->get(),
            'runs' => PncpSyncRun::query()->latest('started_at')->limit(20)->get(),
            'recent' => (clone $notices)->with('items:id,public_notice_id')->latest('pncp_updated_at')->limit(20)->get(),
            'lastRun' => PncpSyncRun::query()->where('status', 'ok')->latest('finished_at')->first(),
        ]);
    }
}

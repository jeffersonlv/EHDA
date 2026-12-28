<?php

namespace App\Models\Pncp;

use Illuminate\Database\Eloquent\Model;

/** Registro de uma execução do coletor (banco "pncp"). */
class PncpSyncRun extends Model
{
    protected $connection = 'pncp';

    protected $table = 'pncp_sync_runs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}

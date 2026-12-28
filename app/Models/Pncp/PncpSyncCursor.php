<?php

namespace App\Models\Pncp;

use Illuminate\Database\Eloquent\Model;

/** Ponto de retomada e backoff por tipo de consulta (banco "pncp"). */
class PncpSyncCursor extends Model
{
    protected $connection = 'pncp';

    protected $table = 'pncp_sync_cursors';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'last_success_at' => 'datetime',
            'retry_at' => 'datetime',
        ];
    }
}

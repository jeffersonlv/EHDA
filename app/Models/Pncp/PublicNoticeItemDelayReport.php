<?php

namespace App\Models\Pncp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relato de demora na busca de itens de uma licitação do PNCP. Tabela global, sem company_id (ADR-0003).
 */
class PublicNoticeItemDelayReport extends Model
{
    protected $connection = 'pncp';

    protected $table = 'public_notice_item_delay_reports';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'queued_at' => 'datetime',
            'reported_at' => 'datetime',
        ];
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(PublicNotice::class, 'public_notice_id');
    }
}

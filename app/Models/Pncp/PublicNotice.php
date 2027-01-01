<?php

namespace App\Models\Pncp;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Licitação publicada no PNCP (ADR-0023). Tabela global e pública, sem company_id (ADR-0003).
 * Fica no banco "pncp" (D11): não há chave estrangeira nem JOIN com o banco principal.
 */
class PublicNotice extends Model
{
    protected $connection = 'pncp';

    protected $table = 'public_notices';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'estimated_value' => 'decimal:2',
            'budget_secret' => 'boolean',
            'is_valid' => 'boolean',
            'proposals_open_at' => 'datetime',
            'proposals_close_at' => 'datetime',
            'pncp_updated_at' => 'datetime',
            'items_collected_at' => 'datetime',
            'items_for_update_at' => 'datetime',
            'items_retry_at' => 'datetime',
            'files_collected_at' => 'datetime',
            'files_for_update_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PublicNoticeItem::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(PublicNoticeFile::class);
    }

    /**
     * Os itens estão na fila do coletor: nunca coletados, ou marcados para atualização depois da última coleta.
     */
    public function itemsQueued(): bool
    {
        return $this->items_for_update_at !== null
            && ($this->items_collected_at === null || $this->items_for_update_at->gt($this->items_collected_at));
    }

    /**
     * Tempo que falta para o fim das propostas; null se já encerrou.
     *
     * @return array{days: int, hours: int, minutes: int}|null
     */
    public function timeUntilClose(CarbonInterface $now): ?array
    {
        $seconds = (int) floor($now->diffInSeconds($this->proposals_close_at, false));

        if ($seconds <= 0) {
            return null;
        }

        return [
            'days' => intdiv($seconds, 86400),
            'hours' => intdiv($seconds % 86400, 3600),
            'minutes' => intdiv($seconds % 3600, 60),
        ];
    }
}

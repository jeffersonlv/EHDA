<?php

namespace App\Models\Pncp;

use Illuminate\Database\Eloquent\Model;

/** Item de uma licitação do PNCP (banco "pncp", tabela global, ADR-0023). */
class PublicNoticeItem extends Model
{
    protected $connection = 'pncp';

    protected $table = 'public_notice_items';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'estimated_unit_price' => 'decimal:4',
        ];
    }
}

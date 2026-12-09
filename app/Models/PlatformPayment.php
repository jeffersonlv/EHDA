<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pagamento recebido pela plataforma (A06a, RF5). Somente inclusão.
 */
class PlatformPayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'amount_cents' => 'integer',
            'fee_cents' => 'integer',
            'net_cents' => 'integer',
        ];
    }
}

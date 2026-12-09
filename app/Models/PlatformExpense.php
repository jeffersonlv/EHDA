<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Saída da plataforma (A06a, RF13). Somente inclusão: correção é um estorno (adjusts_expense_id), nunca edição.
 */
class PlatformExpense extends Model
{
    public const CATEGORIES = ['tax', 'investment', 'purchase', 'other'];

    public const RECURRENCES = ['once', 'monthly', 'annual'];

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'incurred_on' => 'date:Y-m-d',
            'recurs_until' => 'date:Y-m-d',
            'amount_cents' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}

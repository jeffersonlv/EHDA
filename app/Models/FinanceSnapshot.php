<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fotografia mensal fechada (RF6): gravada uma vez, nunca atualizada.
 */
class FinanceSnapshot extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'month' => 'date:Y-m-d',
            'data' => 'array',
            'created_at' => 'datetime',
        ];
    }
}

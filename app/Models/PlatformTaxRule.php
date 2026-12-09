<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Alíquota de imposto sobre o realizado, vigente a partir de uma data (A06a, RF12). Somente inclusão.
 */
class PlatformTaxRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'rate_bp' => 'integer',
        ];
    }
}

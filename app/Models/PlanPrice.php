<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Preço de lista de um plano em um ciclo (A06). Fonte do valor sugerido ao criar ou trocar um plano.
 * Não usa BelongsToCompany: é tabela da plataforma.
 */
class PlanPrice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Cota de armazenamento de um plano definida pelo administrador da plataforma. Não é de empresa: vale para todas.
 */
class PlanStorageLimit extends Model
{
    protected $fillable = ['plan', 'storage_mb'];

    protected function casts(): array
    {
        return ['storage_mb' => 'integer'];
    }
}

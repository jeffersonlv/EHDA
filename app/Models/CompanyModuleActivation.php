<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * Ativação de um módulo adicional por empresa (ADR-0024). Uma linha por empresa e módulo; ausência = desativado.
 */
class CompanyModuleActivation extends Model
{
    use Auditable, BelongsToCompany, HasPublicUuid;

    protected $guarded = ['company_id', 'changed_by'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'changed_at' => 'datetime',
        ];
    }
}

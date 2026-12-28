<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * Ativação do módulo "Licitações abertas" por empresa (ADR-0023). Uma linha por empresa, desativada por padrão.
 */
class CompanyPublicNoticeActivation extends Model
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

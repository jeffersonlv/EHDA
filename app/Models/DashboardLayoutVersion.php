<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Foto do layout do dashboard antes de uma alteração (ADR-0031). Só o LayoutService grava.
 */
class DashboardLayoutVersion extends Model
{
    use BelongsToCompany, HasPublicUuid;

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['reason', 'layout'];

    protected function casts(): array
    {
        return ['layout' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Widget no dashboard de um usuário (ADR-0031). Posição, largura e visibilidade só o LayoutService grava.
 */
class DashboardWidget extends Model
{
    use BelongsToCompany, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['widget', 'position', 'width', 'hidden'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'width' => 'integer', 'hidden' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

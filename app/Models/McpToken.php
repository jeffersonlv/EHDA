<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token pessoal do servidor MCP (A04c). Pertence a um usuário da empresa e age com as permissões dele.
 * Guarda só o hash; o token em claro é mostrado uma vez, na criação.
 */
class McpToken extends Model
{
    use BelongsToCompany, HasPublicUuid;

    protected $fillable = ['name', 'expires_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
            'refresh_expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(CarbonImmutable $now): bool
    {
        return $this->revoked_at === null && $this->expires_at !== null && $this->expires_at->toImmutable()->gt($now);
    }
}

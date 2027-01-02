<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensagem da conversa de um chamado (ADR-0028). Autor e origem vêm do servidor.
 */
class SupportTicketMessage extends Model
{
    use Auditable, BelongsToCompany, HasPublicUuid;

    protected $fillable = ['body'];

    /** @var list<string> */
    protected array $auditSummarized = ['body'];

    protected function casts(): array
    {
        return ['from_support' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

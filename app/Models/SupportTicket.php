<?php

namespace App\Models;

use App\Enums\SupportTicketStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Database\Factories\SupportTicketFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Chamado de suporte aberto por um usuário da empresa (ADR-0028). Situação, datas e leitura só o
 * SupportTicketService grava.
 */
class SupportTicket extends Model
{
    /** @use HasFactory<SupportTicketFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    protected $fillable = ['subject', 'page', 'user_agent'];

    /** @var list<string> */
    protected array $auditSummarized = ['subject', 'page', 'user_agent'];

    /** @var list<string> */
    protected array $auditIgnored = ['unread_by_requester', 'last_message_at'];

    protected function casts(): array
    {
        return [
            'status' => SupportTicketStatus::class,
            'unread_by_requester' => 'boolean',
            'last_message_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('id');
    }

    /** O Admin da empresa vê todos os chamados dela; os demais, só os próprios. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isCompanyAdmin() ? $query : $query->where('user_id', $user->getKey());
    }

    public function isClosed(): bool
    {
        return $this->status === SupportTicketStatus::Closed;
    }
}

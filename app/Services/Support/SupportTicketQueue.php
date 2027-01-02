<?php

namespace App\Services\Support;

use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fila de chamados do admin da plataforma (ADR-0028): único lugar que lê chamados de todas as empresas.
 * Só é usada em rotas "platform-admin".
 */
class SupportTicketQueue
{
    public function paginate(?SupportTicketStatus $status): LengthAwarePaginator
    {
        return $this->query()
            ->with(['company', 'user'])
            ->when($status, fn (Builder $q) => $q->where('status', $status->value))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [SupportTicketStatus::Open->value])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
    }

    public function find(string $uuid): SupportTicket
    {
        return $this->query()
            ->with(['company', 'user', 'messages' => fn ($q) => $q->withoutGlobalScope('company')->with('user')])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    public function openCount(): int
    {
        return $this->query()->where('status', SupportTicketStatus::Open->value)->count();
    }

    private function query(): Builder
    {
        return SupportTicket::query()->withoutGlobalScope('company');
    }
}

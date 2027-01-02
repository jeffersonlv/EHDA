<?php

namespace App\Support;

use App\Enums\QuoteStatus;
use App\Enums\TenderStatus;
use App\Models\Document;
use App\Models\Quote;
use App\Models\SupportTicket;
use App\Models\Tender;
use App\Models\User;
use App\Services\Support\SupportTicketQueue;

/**
 * Contadores do menu (config/ehda.php → navigation.*.badge). Só é chamado para itens
 * visíveis (o usuário já tem "Ver" no módulo); null esconde o contador.
 */
class NavigationBadges
{
    /**
     * Contagens já conhecidas NESTA requisição (o painel as calcula nas próprias consultas): evita repetir as 3
     * contagens. Descartadas ao terminar a requisição (processo de teste, Octane ou fila nunca reaproveitam número velho).
     *
     * @var array<string, int>
     */
    private array $known = [];

    public function remember(string $key, int $count): void
    {
        if ($this->known === []) {
            app()->terminating(function () {
                $this->known = [];
            });
        }

        $this->known[$key] = $count;
    }

    public function resolve(string $key, User $user): ?int
    {
        $count = $this->known[$key] ?? match ($key) {
            // Documentos gerais vencidos + vencendo (uma consulta count).
            'documents.alerts' => $user->company === null ? 0 : Document::query()->general()->needsAttention($user->company)->count(),
            // Editais com sessão encerrada aguardando resultado (fila de pendentes, ADR-0004).
            'tenders.pending' => Tender::query()->where('status', TenderStatus::Pending->value)->count(),
            // Orçamentos aguardando feedback do fornecedor (M3).
            'quotes.awaiting' => Quote::query()->where('status', QuoteStatus::Awaiting->value)->count(),
            // Chamados (ADR-0028): respostas que quem abriu ainda não leu; na plataforma, os que aguardam o suporte.
            'support.unread' => SupportTicket::query()->where('user_id', $user->getKey())->where('unread_by_requester', true)->count(),
            'support.open' => app(SupportTicketQueue::class)->openCount(),
            default => 0,
        };

        return $count > 0 ? $count : null;
    }
}

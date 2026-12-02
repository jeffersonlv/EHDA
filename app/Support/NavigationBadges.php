<?php

namespace App\Support;

use App\Enums\QuoteStatus;
use App\Enums\TenderStatus;
use App\Models\Document;
use App\Models\Quote;
use App\Models\Tender;
use App\Models\User;

/**
 * Contadores do menu (config/ehda.php → navigation.*.badge). Só é chamado para itens
 * visíveis (o usuário já tem "Ver" no módulo); null esconde o contador.
 */
class NavigationBadges
{
    public function resolve(string $key, User $user): ?int
    {
        $count = match ($key) {
            // Documentos gerais vencidos + vencendo (uma consulta count).
            'documents.alerts' => $user->company === null ? 0 : Document::query()->general()->needsAttention($user->company)->count(),
            // Editais com sessão encerrada aguardando resultado (fila de pendentes, ADR-0004).
            'tenders.pending' => Tender::query()->where('status', TenderStatus::Pending->value)->count(),
            // Orçamentos aguardando feedback do fornecedor (M3).
            'quotes.awaiting' => Quote::query()->where('status', QuoteStatus::Awaiting->value)->count(),
            default => 0,
        };

        return $count > 0 ? $count : null;
    }
}

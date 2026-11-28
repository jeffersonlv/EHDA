<?php

namespace App\Services\Tenders;

use App\Enums\TenderStatus;
use App\Models\Tender;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;

/**
 * Único ponto que grava tenders.status e status_pending (D1). Recalcula pelos itens com uma
 * consulta agregada e grava só se mudou (saveQuietly + auditoria tenders.status_changed).
 * Chamado pelo TenderService (trigger "user"), pelo comando agendado ("job") e, no M5,
 * pela tela de resultado. Funciona sem usuário logado (forCompany).
 */
class TenderStatusUpdater
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function refresh(Tender $tender, CarbonImmutable $now, string $trigger = 'user'): bool
    {
        $results = $tender->items()->forCompany($tender->company_id)->reorder()->distinct()->pluck('result');
        $status = TenderStatusResolver::derive($results, $tender->sessionPassed($now));
        $pending = $status === TenderStatus::Pending;
        $from = $tender->status;

        if ($from === $status && (bool) $tender->status_pending === $pending) {
            return false;
        }

        $tender->forceFill(['status' => $status, 'status_pending' => $pending])->saveQuietly();

        $this->audit->log('tenders.status_changed', $tender, [
            'from' => $from?->value,
            'to' => $status->value,
            'trigger' => $trigger,
        ]);

        return true;
    }
}

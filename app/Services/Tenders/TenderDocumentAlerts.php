<?php

namespace App\Services\Tenders;

use App\Models\Company;
use App\Models\Document;
use App\Models\Tender;
use Illuminate\Support\Collection;

/**
 * Alerta de validade (ADR-0006, D7): documentos (gerais anexados e específicos) que vencem
 * antes da data LOCAL da sessão. Vencer no próprio dia da sessão não alerta.
 */
final class TenderDocumentAlerts
{
    /**
     * Usa as relações já carregadas quando houver (documents, generalDocuments).
     *
     * @return Collection<int, Document>
     */
    public static function for(Tender $tender, Company $company): Collection
    {
        $date = $tender->sessionDate($company);
        $general = $tender->relationLoaded('generalDocuments') ? $tender->generalDocuments : $tender->generalDocuments()->get();
        $specific = $tender->relationLoaded('documents') ? $tender->documents : $tender->documents()->get();

        return $general->concat($specific)->filter(fn (Document $d) => $d->expiresBefore($date))->values();
    }
}

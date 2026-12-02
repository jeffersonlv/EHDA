<?php

namespace App\Services\Quotes;

use App\Models\Company;
use App\Models\Quote;

/**
 * Número sequencial por empresa (ORC-0241). Chamar dentro da transação: a linha da empresa é
 * travada, o que serializa a numeração em SQLite e MySQL; unique(company_id, number) é a rede.
 */
class QuoteNumberer
{
    public function next(Company $company): int
    {
        Company::query()->whereKey($company->getKey())->lockForUpdate()->first();

        return ((int) Quote::query()->forCompany($company)->max('number')) + 1;
    }
}

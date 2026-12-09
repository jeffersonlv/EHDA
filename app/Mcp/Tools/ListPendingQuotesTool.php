<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Quote;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

class ListPendingQuotesTool extends BaseTool
{
    public function name(): string
    {
        return 'list_pending_quotes';
    }

    public function description(): string
    {
        return 'Lista os pedidos de orçamento ainda sem resposta, do mais antigo ao mais recente, com os dias de espera.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'page' => ['type' => 'integer', 'minimum' => 1],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['quotes.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        Validator::make($args, ['page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1'])->validate();

        $page = $this->page($args);
        $size = $this->pageSize($args);
        $now = CarbonImmutable::now($company->timezone());

        $rows = Quote::query()
            ->with(['supplier', 'tenderItem.tender'])
            ->whereNull('answered_at')
            ->orderBy('requested_at')
            ->offset(($page - 1) * $size)->limit($size + 1)
            ->get();

        $paged = $this->paged($rows, $page, $size);
        $paged['items'] = array_map(function (Quote $quote) use ($now, $company) {
            $requested = $quote->requested_at === null ? null : CarbonImmutable::parse((string) $quote->requested_at, $company->timezone());

            return [
                'uuid' => $quote->uuid,
                'supplier' => $quote->supplier?->name,
                'tender_number' => $quote->tenderItem?->tender?->number,
                'item_number' => $quote->tenderItem?->number,
                'requested_at' => $requested?->toIso8601String(),
                'days_waiting' => $requested === null ? null : (int) $requested->diffInDays($now),
            ];
        }, $paged['items']);

        return ['data' => $paged, 'rows' => count($paged['items'])];
    }
}

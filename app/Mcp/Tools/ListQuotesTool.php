<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/**
 * Lista os orçamentos da empresa, respondidos e pendentes, do mais recente ao mais antigo. Sem anexos nem CNPJ.
 */
class ListQuotesTool extends BaseTool
{
    public function name(): string
    {
        return 'list_quotes';
    }

    public function description(): string
    {
        return 'Lista os orçamentos da empresa: número, produto, fornecedor, situação (respondido ou aguardando), preço e data do pedido. Aceita filtro por situação e paginação (até 10 por página).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'status' => ['type' => 'string', 'enum' => ['answered', 'awaiting']],
                'page' => ['type' => 'integer', 'minimum' => 1],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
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
        Validator::make($args, [
            'status' => 'nullable|in:answered,awaiting',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1',
        ])->validate();

        $page = $this->page($args);
        $size = $this->pageSize($args);
        $status = $args['status'] ?? null;

        $rows = Quote::query()
            ->with(['supplier', 'product'])
            ->when($status === 'answered', fn ($query) => $query->whereNotNull('answered_at'))
            ->when($status === 'awaiting', fn ($query) => $query->whereNull('answered_at'))
            ->orderByDesc('requested_at')->orderByDesc('number')
            ->offset(($page - 1) * $size)->limit($size + 1)
            ->get();

        $paged = $this->paged($rows, $page, $size);
        $paged['items'] = array_map(fn (Quote $quote) => [
            'uuid' => $quote->uuid,
            'number' => $quote->number,
            'product' => $quote->product?->name,
            'supplier' => $quote->supplier?->name,
            'status' => $quote->answered_at === null ? 'awaiting' : 'answered',
            'price' => $quote->price === null ? null : (string) $quote->price,
            'requested_at' => $quote->requested_at?->toDateString(),
        ], $paged['items']);

        return ['data' => $paged, 'rows' => count($paged['items'])];
    }
}

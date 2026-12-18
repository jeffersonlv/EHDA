<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Services\Quotes\QuoteComparison;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Comparativo de orçamentos de um produto (só leitura). A conta fica no QuoteComparison, a mesma da tela.
 * Mostra até 10 linhas; os totais das linhas são os da tela para a quantidade pedida.
 */
class CompareQuotesTool extends BaseTool
{
    private const ROWS_MAX = 10;

    public function name(): string
    {
        return 'compare_quotes';
    }

    public function description(): string
    {
        return 'Comparativo de orçamentos de um produto, com o menor preço, o menor custo total e o menor prazo. '
            .'Produto pelo uuid de list_products. Quantidade com ponto decimal, ex.: "2.500"; sem ela usa a quantidade de referência. Período: 30, 60 ou all. Mostra até 10 linhas.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'product' => ['type' => 'string', 'description' => 'uuid do produto.'],
                'quantity' => ['type' => 'string', 'description' => 'Quantidade Q, ex.: "2.500". Opcional.'],
                'period' => ['type' => 'string', 'enum' => ['30', '60', 'all']],
            ],
            'required' => ['product'],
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
            'product' => ['required', 'uuid'],
            'quantity' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,3})?$/'],
            'period' => ['nullable', 'in:30,60,all'],
        ])->validate();

        $product = Product::query()->where('uuid', $args['product'])->first()
            ?? throw ValidationException::withMessages(['product' => 'Produto não encontrado nesta empresa.']);

        $period = $args['period'] ?? 'all';
        $quotes = Quote::query()->with(['supplier:id,uuid,name'])
            ->where('product_id', $product->getKey())->orderBy('number')->get();

        $latest = $quotes->sortByDesc(fn (Quote $q) => [$q->requested_at->toDateString(), $q->number])->first();
        $quantity = $args['quantity'] ?? ($latest !== null ? (string) $latest->reference_quantity : null);
        $result = QuoteComparison::build($quotes, $quantity, $company, $period);

        $rows = array_slice($result['rows'], 0, self::ROWS_MAX);

        $data = [
            'product' => $product->name,
            'unit' => $latest?->unit,
            'quantity' => $quantity,
            'period' => $period,
            'answered' => $result['answered'],
            'waiting' => $result['waiting'],
            'total' => $result['total'],
            'oldest_waiting_days' => $result['oldest_waiting_days'],
            'rows' => array_map(fn (array $row) => [
                'code' => $row['quote']->code(),
                'supplier' => $row['quote']->supplier?->name,
                'status' => $row['quote']->status?->label(),
                'price' => $row['quote']->price === null ? null : (string) $row['quote']->price,
                'freight' => $row['quote']->freight === null ? null : (string) $row['quote']->freight,
                'tax_pct' => $row['quote']->tax_pct === null ? null : (string) $row['quote']->tax_pct,
                'lead_time_days' => $row['quote']->lead_time_days,
                'total' => $row['total'] === null ? null : Money::format($row['total']),
                'answered_at' => $this->iso($row['quote']->answered_at, $company),
                'lowest_price' => $row['lowest_price'],
                'lowest_cost' => $row['lowest_cost'],
                'lowest_lead' => $row['lowest_lead'],
                'freight_missing' => $row['freight_missing'],
                'other_quantity' => $row['other_quantity'],
            ], $rows),
        ];

        return ['data' => $data, 'rows' => count($rows)];
    }
}

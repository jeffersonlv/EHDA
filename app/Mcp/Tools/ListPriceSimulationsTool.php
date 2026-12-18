<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/** Simulações salvas da empresa, mais recentes primeiro. Só leitura, até 10 por página. */
class ListPriceSimulationsTool extends BaseTool
{
    public function name(): string
    {
        return 'list_price_simulations';
    }

    public function description(): string
    {
        return 'Lista as simulações de preço salvas da empresa: título, custo, quantidade, preço final e margem. Busca por título e paginação (até 10 por página).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'maxLength' => 100],
                'page' => ['type' => 'integer', 'minimum' => 1],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
            ],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['calculator.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        Validator::make($args, ['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1'])->validate();

        $page = $this->page($args);
        $size = $this->pageSize($args);
        $q = $this->text($args['q'] ?? null);

        $rows = PriceSimulation::query()
            ->when($q !== null, fn ($query) => $query->where('title', 'like', $this->likeTerm($q)))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->offset(($page - 1) * $size)->limit($size + 1)
            ->get();

        $paged = $this->paged($rows, $page, $size);
        $paged['items'] = array_map(fn (PriceSimulation $s) => [
            'uuid' => $s->uuid,
            'title' => $s->title,
            'cost' => (string) $s->cost,
            'quantity' => (string) $s->quantity,
            'final_price' => (string) $s->final_price,
            'net_margin' => $s->net_margin === null ? null : (string) $s->net_margin,
            'worth_it' => $s->worth_it,
        ], $paged['items']);

        return ['data' => $paged, 'rows' => count($paged['items'])];
    }
}

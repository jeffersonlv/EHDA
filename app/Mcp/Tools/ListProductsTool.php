<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/**
 * Lista os produtos da empresa. Serve para achar o uuid que create_tender pede. Sem preços nem especificações longas.
 */
class ListProductsTool extends BaseTool
{
    public function name(): string
    {
        return 'list_products';
    }

    public function description(): string
    {
        return 'Lista os produtos da empresa por nome, com uuid, tipo e unidade. Aceita busca por nome e paginação (até 10 por página).';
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
        return ['products.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        Validator::make($args, ['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1'])->validate();

        $page = $this->page($args);
        $size = $this->pageSize($args);
        $q = $this->text($args['q'] ?? null);

        $rows = Product::query()
            ->when($q !== null, fn ($query) => $query->where('name', 'like', $this->likeTerm($q)))
            ->orderBy('name')
            ->offset(($page - 1) * $size)->limit($size + 1)
            ->get();

        $paged = $this->paged($rows, $page, $size);
        $paged['items'] = array_map(fn (Product $product) => [
            'uuid' => $product->uuid,
            'name' => $product->name,
            'type' => $product->type,
            'unit' => $product->unit,
        ], $paged['items']);

        return ['data' => $paged, 'rows' => count($paged['items'])];
    }
}

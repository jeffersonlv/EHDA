<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class ListSuppliersTool extends BaseTool
{
    public function name(): string
    {
        return 'list_suppliers';
    }

    public function description(): string
    {
        return 'Lista os fornecedores da empresa por nome. Não devolve CNPJ nem contatos. Aceita busca por nome e paginação (até 50 por página).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'maxLength' => 100],
                'page' => ['type' => 'integer', 'minimum' => 1],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['suppliers.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        Validator::make($args, ['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1'])->validate();

        $page = $this->page($args);
        $size = $this->pageSize($args);
        $q = $this->text($args['q'] ?? null);

        $rows = Supplier::query()
            ->when($q !== null, fn ($query) => $query->where('name', 'like', $this->likeTerm($q)))
            ->orderBy('name')
            ->offset(($page - 1) * $size)->limit($size + 1)
            ->get();

        $paged = $this->paged($rows, $page, $size);
        $paged['items'] = array_map(fn (Supplier $s) => [
            'uuid' => $s->uuid,
            'name' => $s->name,
            'active' => (bool) $s->active,
        ], $paged['items']);

        return ['data' => $paged, 'rows' => count($paged['items'])];
    }
}

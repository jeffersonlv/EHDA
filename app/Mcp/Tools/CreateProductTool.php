<?php

namespace App\Mcp\Tools;

use App\Enums\ProductType;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\Products\ProductService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateProductTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'create_product';
    }

    public function description(): string
    {
        return 'Prévia do cadastro de um produto ou serviço. Use o uuid do segmento de list_segments. Não grava: mostre a prévia ao usuário e, se ele confirmar, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'maxLength' => 190],
                'type' => ['type' => 'string', 'enum' => ['product', 'service']],
                'segment' => ['type' => 'string', 'description' => 'uuid do segmento, como vem em list_segments.'],
                'unit' => ['type' => 'string', 'maxLength' => 30],
                'description' => ['type' => 'string', 'maxLength' => 5000],
                'specification' => ['type' => 'string', 'maxLength' => 20000],
                'suppliers' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string'], 'description' => 'uuids de fornecedores, como vêm em list_suppliers.'],
            ],
            'required' => ['name', 'type', 'segment'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['products.create'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $data = Validator::make($args, [
            'name' => ['required', 'string', 'max:190', Rule::unique('products', 'name')->where('company_id', $company->getKey())],
            'type' => ['required', Rule::enum(ProductType::class)],
            'segment' => ['required', 'string', 'uuid', Rule::exists('segments', 'uuid')->where('company_id', $company->getKey())],
            'unit' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:5000'],
            'specification' => ['nullable', 'string', 'max:20000'],
            'suppliers' => ['sometimes', 'array', 'max:100'],
            'suppliers.*' => ['uuid', 'distinct', Rule::exists('suppliers', 'uuid')->where('company_id', $company->getKey())],
        ])->validate();

        return [
            'name' => trim($data['name']),
            'type' => $data['type'],
            'segment' => $data['segment'],
            'unit' => $data['unit'] ?? null,
            'description' => $data['description'] ?? null,
            'specification' => $data['specification'] ?? null,
            'supplier_uuids' => array_values($data['suppliers'] ?? []),
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $product = app(ProductService::class)->save(new Product, $prepared);

        return ['data' => ['uuid' => $product->uuid, 'name' => $product->name], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }
}

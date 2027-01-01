<?php

namespace App\Mcp\Tools;

use App\Enums\ProductType;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\Products\ProductService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateProductTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'update_product';
    }

    public function description(): string
    {
        return 'Prévia da alteração de um produto ou serviço (uuid de list_products). Envie só os campos que mudam; fornecedores, se enviados, substituem a lista atual. Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'product' => ['type' => 'string', 'description' => 'uuid do produto, como vem em list_products.'],
                'name' => ['type' => 'string', 'maxLength' => 190],
                'type' => ['type' => 'string', 'enum' => ['product', 'service']],
                'segment' => ['type' => 'string', 'description' => 'uuid do segmento, como vem em list_segments.'],
                'unit' => ['type' => 'string', 'maxLength' => 30],
                'description' => ['type' => 'string', 'maxLength' => 5000],
                'specification' => ['type' => 'string', 'maxLength' => 20000],
                'suppliers' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string']],
            ],
            'required' => ['product'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['products.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['product' => ['required', 'string', 'uuid']])->validate()['product'];
        $product = Product::query()->where('uuid', $uuid)->with('segment')->first()
            ?? throw ValidationException::withMessages(['product' => 'Produto não encontrado.']);

        $editable = ['name', 'type', 'segment', 'unit', 'description', 'specification'];
        $changed = array_intersect_key($args, array_flip([...$editable, 'suppliers']));

        if ($changed === []) {
            throw ValidationException::withMessages(['product' => 'Informe ao menos um campo para alterar.']);
        }

        $data = Validator::make($changed, [
            'name' => ['sometimes', 'required', 'string', 'max:190', Rule::unique('products', 'name')->where('company_id', $company->getKey())->ignore($product->getKey())],
            'type' => ['sometimes', 'required', Rule::enum(ProductType::class)],
            'segment' => ['sometimes', 'required', 'string', 'uuid', Rule::exists('segments', 'uuid')->where('company_id', $company->getKey())],
            'unit' => ['sometimes', 'nullable', 'string', 'max:30'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'specification' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'suppliers' => ['sometimes', 'array', 'max:100'],
            'suppliers.*' => ['uuid', 'distinct', Rule::exists('suppliers', 'uuid')->where('company_id', $company->getKey())],
        ])->validate();

        $prepared = [
            'product' => $product->uuid,
            'name' => trim($data['name'] ?? $product->name),
            'type' => $data['type'] ?? $product->type->value,
            'segment' => $data['segment'] ?? $product->segment->uuid,
            'unit' => array_key_exists('unit', $data) ? $data['unit'] : $product->unit,
            'description' => array_key_exists('description', $data) ? $data['description'] : $product->description,
            'specification' => array_key_exists('specification', $data) ? $data['specification'] : $product->specification,
        ];

        if (array_key_exists('suppliers', $data)) {
            $prepared['supplier_uuids'] = array_values($data['suppliers']);
        }

        return $prepared;
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $product = Product::query()->where('uuid', $prepared['product'])->firstOrFail();
        $data = array_diff_key($prepared, ['product' => true]);

        $product = app(ProductService::class)->save($product, $data);

        return ['data' => ['uuid' => $product->uuid, 'name' => $product->name], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }
}

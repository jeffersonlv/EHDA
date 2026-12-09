<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Supplier;
use App\Models\User;
use App\Rules\Cnpj;
use App\Services\Suppliers\SupplierService;
use App\Support\Cnpj as CnpjValue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateSupplierTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'create_supplier';
    }

    public function description(): string
    {
        return 'Prévia do cadastro de um fornecedor. Não grava: mostre a prévia ao usuário e, se ele confirmar, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'maxLength' => 120],
                'legal_name' => ['type' => 'string', 'maxLength' => 190],
                'cnpj' => ['type' => 'string', 'description' => 'CNPJ com ou sem máscara. Opcional.'],
            ],
            'required' => ['name', 'legal_name'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['suppliers.create'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        // O CNPJ entra só com dígitos, como é gravado: a regra de duplicidade compara a forma gravada.
        if (is_string($args['cnpj'] ?? null)) {
            // CNPJ é opcional: vazio vira null.
            $cnpj = CnpjValue::normalize($args['cnpj']);
            $args['cnpj'] = $cnpj === '' ? null : $cnpj;
        }

        $data = Validator::make($args, [
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['required', 'string', 'max:190'],
            'cnpj' => ['nullable', 'string', new Cnpj, Rule::unique('suppliers', 'cnpj')->where('company_id', $company->getKey())],
        ])->validate();

        return [
            'name' => trim($data['name']),
            'legal_name' => trim($data['legal_name']),
            'cnpj' => isset($data['cnpj']) ? CnpjValue::normalize($data['cnpj']) : null,
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $supplier = app(SupplierService::class)->save(new Supplier, [
            'name' => $prepared['name'],
            'legal_name' => $prepared['legal_name'],
            'cnpj' => $prepared['cnpj'],
            'active' => true,
        ]);

        return ['data' => ['uuid' => $supplier->uuid, 'name' => $supplier->name], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }
}

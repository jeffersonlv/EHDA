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
use Illuminate\Validation\ValidationException;

/**
 * Edição de fornecedor via MCP: só os campos enviados mudam. Contatos e produtos não são tocados aqui.
 * Prévia primeiro; grava só com confirm_action.
 */
class UpdateSupplierTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'update_supplier';
    }

    public function description(): string
    {
        return 'Prévia da alteração de um fornecedor (pelo uuid de list_suppliers). Envie só os campos que mudam. Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'supplier' => ['type' => 'string', 'description' => 'uuid do fornecedor, como vem em list_suppliers.'],
                'name' => ['type' => 'string', 'maxLength' => 120],
                'legal_name' => ['type' => 'string', 'maxLength' => 190],
                'cnpj' => ['type' => 'string', 'description' => 'CNPJ com ou sem máscara. Vazio apaga.'],
                'active' => ['type' => 'boolean'],
            ],
            'required' => ['supplier'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['suppliers.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['supplier' => ['required', 'string', 'uuid']])->validate()['supplier'];
        $supplier = $this->supplier($uuid);

        $changes = [];

        foreach (['name', 'legal_name', 'cnpj'] as $field) {
            if (array_key_exists($field, $args)) {
                $value = is_string($args[$field]) ? trim($args[$field]) : null;
                $changes[$field] = $value === '' ? null : $value;
            }
        }

        if (array_key_exists('active', $args)) {
            $changes['active'] = (bool) $args['active'];
        }

        if (array_key_exists('cnpj', $changes) && $changes['cnpj'] !== null) {
            $changes['cnpj'] = CnpjValue::normalize($changes['cnpj']);
        }

        if ($changes === []) {
            throw ValidationException::withMessages(['supplier' => 'Informe ao menos um campo para alterar.']);
        }

        $data = Validator::make($changes, [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:190'],
            'cnpj' => ['sometimes', 'nullable', 'string', new Cnpj, Rule::unique('suppliers', 'cnpj')->where('company_id', $company->getKey())->ignore($supplier->getKey())],
            'active' => ['sometimes', 'boolean'],
        ])->validate();

        return ['supplier' => $supplier->uuid, 'changes' => $data];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $supplier = $this->supplier($prepared['supplier']);

        app(SupplierService::class)->save($supplier, $prepared['changes']);

        return ['data' => ['uuid' => $supplier->uuid, 'name' => $supplier->fresh()->name], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Fornecedor da empresa do token; outro retorna "não encontrado". */
    private function supplier(string $uuid): Supplier
    {
        return Supplier::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['supplier' => 'Fornecedor não encontrado.']);
    }
}

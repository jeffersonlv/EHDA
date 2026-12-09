<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AddSupplierContactTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'add_supplier_contact';
    }

    public function description(): string
    {
        return 'Prévia de um contato novo para um fornecedor (pelo uuid). Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'supplier' => ['type' => 'string', 'description' => 'uuid do fornecedor, como vem em list_suppliers.'],
                'name' => ['type' => 'string', 'maxLength' => 120],
                'email' => ['type' => 'string', 'maxLength' => 190],
                'phone' => ['type' => 'string', 'maxLength' => 20],
            ],
            'required' => ['supplier', 'name'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['suppliers.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $data = Validator::make($args, [
            'supplier' => ['required', 'string', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]+$/'],
        ])->validate();

        $supplier = $this->supplier($data['supplier']);

        return [
            'supplier' => $supplier->uuid,
            'name' => trim($data['name']),
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $supplier = $this->supplier($prepared['supplier']);

        $contact = new SupplierContact(['name' => $prepared['name'], 'email' => $prepared['email'], 'phone' => $prepared['phone']]);
        $contact->supplier_id = $supplier->getKey();
        $contact->save();

        return ['data' => ['uuid' => $contact->uuid, 'supplier' => $supplier->uuid], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Fornecedor da empresa do token; outro retorna "não encontrado" (A04c §3 item 2). */
    private function supplier(string $uuid): Supplier
    {
        return Supplier::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['supplier' => 'Fornecedor não encontrado.']);
    }
}

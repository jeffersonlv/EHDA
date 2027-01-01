<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GetSupplierTool extends BaseTool
{
    public function name(): string
    {
        return 'get_supplier';
    }

    public function description(): string
    {
        return 'Ficha completa de um fornecedor pelo uuid (de list_suppliers): nome, razão social, CNPJ, situação e contatos. Não traz catálogo nem histórico de orçamentos.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'supplier' => ['type' => 'string', 'description' => 'uuid do fornecedor, como vem em list_suppliers.'],
            ],
            'required' => ['supplier'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['suppliers.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['supplier' => ['required', 'string', 'uuid']])->validate()['supplier'];

        $supplier = Supplier::query()->where('uuid', $uuid)->with('contacts')->first()
            ?? throw ValidationException::withMessages(['supplier' => 'Fornecedor não encontrado.']);

        return ['data' => [
            'uuid' => $supplier->uuid,
            'name' => $supplier->name,
            'legal_name' => $supplier->legal_name,
            'cnpj' => $supplier->cnpj,
            'active' => (bool) $supplier->active,
            'contacts' => $supplier->contacts->map(fn ($c) => [
                'name' => $c->name,
                'phone' => $c->phone,
                'mobile' => $c->mobile,
                'email' => $c->email,
                'is_primary' => (bool) $c->is_primary,
            ])->values()->all(),
        ], 'rows' => 1];
    }
}

<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\SupplierContact;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Alteração de um contato de fornecedor (nome, e-mail, telefone). Só os campos enviados mudam. Prévia primeiro. */
class UpdateSupplierContactTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'update_supplier_contact';
    }

    public function description(): string
    {
        return 'Prévia da alteração de um contato de fornecedor (uuid de list_suppliers ou do contato). Envie só os campos que mudam; vazio apaga e-mail ou telefone. '
            .'Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'contact' => ['type' => 'string', 'description' => 'uuid do contato.'],
                'name' => ['type' => 'string', 'maxLength' => 120],
                'email' => ['type' => 'string', 'maxLength' => 190],
                'phone' => ['type' => 'string', 'maxLength' => 20],
            ],
            'required' => ['contact'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['suppliers.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['contact' => ['required', 'uuid']])->validate()['contact'];
        $contact = $this->contact($uuid);

        $changes = [];
        foreach (['name', 'email', 'phone'] as $field) {
            if (array_key_exists($field, $args)) {
                $value = is_string($args[$field]) ? trim($args[$field]) : '';
                $changes[$field] = $value === '' ? null : $value;
            }
        }

        if ($changes === []) {
            throw ValidationException::withMessages(['contact' => 'Informe ao menos um campo para alterar.']);
        }

        $data = Validator::make($changes, [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:190'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]+$/'],
        ])->validate();

        return ['contact' => $contact->uuid, 'changes' => $data];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $contact = $this->contact($prepared['contact']);
        $contact->update($prepared['changes']);

        return ['data' => ['uuid' => $contact->uuid, 'name' => $contact->name], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Contato de fornecedor da empresa do token; outro retorna "não encontrado". */
    private function contact(string $uuid): SupplierContact
    {
        return SupplierContact::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['contact' => 'Contato não encontrado.']);
    }
}

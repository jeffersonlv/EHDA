<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Edição de órgão público via MCP. Só altera os campos enviados; os demais ficam como estão.
 * Prévia primeiro; grava só com confirm_action.
 */
class UpdatePublicBodyTool extends BasePublicBodyWriteTool
{
    public function name(): string
    {
        return 'update_public_body';
    }

    public function description(): string
    {
        return 'Prévia da alteração de um órgão público. Envie o uuid (de list_public_bodies) e só os campos que mudam; vazio apaga o campo. '
            .'Não grava: mostre a prévia ao usuário e, se ele confirmar, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => array_merge([
                'public_body' => ['type' => 'string', 'description' => 'uuid do órgão, cadastrado na empresa.'],
                'name' => ['type' => 'string', 'maxLength' => 190],
            ], $this->fieldProperties()),
            'required' => ['public_body'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['public_bodies.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['public_body' => ['required', 'uuid']])->validate()['public_body'];

        $body = $this->findBody($uuid);

        $fields = $this->normalizeFields($args);

        if ($fields === []) {
            throw ValidationException::withMessages(['public_body' => 'Informe ao menos um campo para alterar.']);
        }

        $fields = $this->validateFields($fields, $company, $body->getKey());

        return [
            'public_body' => $body->uuid,
            'fields' => $fields,
            'avisos' => array_key_exists('cnpj', $fields) ? $this->cnpjWarnings($fields['cnpj'], $company, $body->getKey()) : [],
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $body = $this->findBody($prepared['public_body']);
        $fields = $prepared['fields'];

        if (array_key_exists('name', $fields)) {
            $this->purgeTrashedTwin($fields['name'], $body->getKey());
        }

        $body->update($fields);

        return ['data' => ['uuid' => $body->uuid, 'name' => $body->name], 'rows' => 1];
    }
}

<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\PublicBody;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Cadastro de órgão público (M1) via MCP. Prévia primeiro; só grava com confirm_action.
 */
class CreatePublicBodyTool extends BasePublicBodyWriteTool
{
    public function name(): string
    {
        return 'create_public_body';
    }

    public function description(): string
    {
        return 'Prévia de um órgão público novo. Não grava: mostre a prévia ao usuário e, se ele confirmar, chame confirm_action. '
            .'Só o nome é obrigatório; o resto são dados complementares. Sphere: federal, estadual ou municipal. Power: executivo, legislativo ou judiciario. State: sigla da UF.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => array_merge(['name' => ['type' => 'string', 'maxLength' => 190]], $this->fieldProperties()),
            'required' => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['public_bodies.create'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        if (! array_key_exists('name', $args)) {
            throw ValidationException::withMessages(['name' => 'Informe o nome do órgão.']);
        }

        $fields = $this->validateFields($this->normalizeFields($args), $company);

        $data = array_merge(array_fill_keys(array_merge(array_keys(self::FIELD_MAX), array_keys(self::FIELD_ENUM)), null), $fields);

        return [
            'fields' => $data,
            'avisos' => $this->cnpjWarnings($data['cnpj'], $company),
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $fields = $prepared['fields'];

        $this->purgeTrashedTwin($fields['name']);

        $body = PublicBody::query()->create($fields);

        return ['data' => ['uuid' => $body->uuid, 'name' => $body->name], 'rows' => 1];
    }
}

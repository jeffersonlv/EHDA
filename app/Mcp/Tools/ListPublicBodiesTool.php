<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\PublicBody;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/**
 * Lista os órgãos da empresa. Serve para achar o uuid que o update_public_body pede.
 * Não devolve CNPJ, contatos nem observações (ficam na tela).
 */
class ListPublicBodiesTool extends BaseTool
{
    public function name(): string
    {
        return 'list_public_bodies';
    }

    public function description(): string
    {
        return 'Lista os órgãos públicos da empresa por nome, com uuid, esfera, UF e cidade. Não devolve CNPJ, contatos nem observações. Aceita busca por nome e paginação (até 50 por página).';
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
        return ['public_bodies.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        Validator::make($args, ['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1'])->validate();

        $page = $this->page($args);
        $size = $this->pageSize($args);
        $q = $this->text($args['q'] ?? null);

        $rows = PublicBody::query()
            ->when($q !== null, fn ($query) => $query->where('name', 'like', $this->likeTerm($q)))
            ->orderBy('name')
            ->offset(($page - 1) * $size)->limit($size + 1)
            ->get();

        $paged = $this->paged($rows, $page, $size);
        $paged['items'] = array_map(fn (PublicBody $body) => [
            'uuid' => $body->uuid,
            'name' => $body->name,
            'sphere' => $body->sphere,
            'state' => $body->state,
            'city' => $body->city,
        ], $paged['items']);

        return ['data' => $paged, 'rows' => count($paged['items'])];
    }
}

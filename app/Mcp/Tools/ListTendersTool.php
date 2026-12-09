<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Tender;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class ListTendersTool extends BaseTool
{
    public function name(): string
    {
        return 'list_tenders';
    }

    public function description(): string
    {
        return 'Lista os editais da empresa, do mais próximo ao mais distante na sessão. Aceita busca por texto e paginação (até 50 por página).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'maxLength' => 100, 'description' => 'Texto para buscar no objeto ou no número do edital.'],
                'page' => ['type' => 'integer', 'minimum' => 1],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['tenders.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        Validator::make($args, ['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|min:1'])->validate();

        $page = $this->page($args);
        $size = $this->pageSize($args);
        $q = $this->text($args['q'] ?? null);

        $rows = Tender::query()
            ->with('publicBody')
            ->when($q !== null, fn ($query) => $query->where(fn ($w) => $w
                ->where('object', 'like', $this->likeTerm($q))
                ->orWhere('number', 'like', $this->likeTerm($q))))
            ->orderBy('session_at')
            ->offset(($page - 1) * $size)->limit($size + 1)
            ->get();

        $paged = $this->paged($rows, $page, $size);
        $paged['items'] = array_map(fn (Tender $t) => [
            'uuid' => $t->uuid,
            'number' => $t->number,
            'uasg' => $t->uasg,
            'public_body' => $t->publicBody?->name,
            'object' => $t->object,
            'session_at' => $this->iso($t->session_at, $company),
            'status' => $t->status?->value,
        ], $paged['items']);

        return ['data' => $paged, 'rows' => count($paged['items'])];
    }
}

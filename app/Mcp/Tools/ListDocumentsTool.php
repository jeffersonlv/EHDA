<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/** Documentos da empresa (gerais e de edital), só metadados: nome, tipo, validade. Sem arquivo. Até 10 por página. */
class ListDocumentsTool extends BaseTool
{
    public function name(): string
    {
        return 'list_documents';
    }

    public function description(): string
    {
        return 'Lista os documentos da empresa com nome, tipo, validade e se estão vencidos. Não devolve o arquivo. '
            .'Filtro: scope "general" (documentos da empresa) ou "tender" (documentos de editais); só vencidos com expired=true. Até 10 por página.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'scope' => ['type' => 'string', 'enum' => ['general', 'tender']],
                'expired' => ['type' => 'boolean'],
                'page' => ['type' => 'integer', 'minimum' => 1],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
            ],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['documents.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        Validator::make($args, [
            'scope' => 'nullable|in:general,tender',
            'expired' => 'nullable|boolean',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1',
        ])->validate();

        $page = $this->page($args);
        $size = $this->pageSize($args);
        $today = $company->today()->toDateString();

        $rows = Document::query()->with('tender:id,uuid,number')
            ->when(($args['scope'] ?? null) === 'general', fn ($query) => $query->general())
            ->when(($args['scope'] ?? null) === 'tender', fn ($query) => $query->specific())
            ->when(($args['expired'] ?? false) === true, fn ($query) => $query->expired($company))
            ->orderBy('name')
            ->offset(($page - 1) * $size)->limit($size + 1)
            ->get();

        $paged = $this->paged($rows, $page, $size);
        $paged['items'] = array_map(fn (Document $document) => [
            'uuid' => $document->uuid,
            'name' => $document->name,
            'type' => $document->type?->value,
            'valid_until' => $document->valid_until?->toDateString(),
            'expired' => $document->valid_until !== null && $document->valid_until->toDateString() < $today,
            'scope' => $document->tender_id === null ? 'general' : 'tender',
            'tender' => $document->tender?->number,
        ], $paged['items']);

        return ['data' => $paged, 'rows' => count($paged['items'])];
    }
}

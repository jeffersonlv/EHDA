<?php

namespace App\Mcp\Tools;

use App\Enums\DocumentType;
use App\Models\Company;
use App\Models\Document;
use App\Models\User;
use App\Services\Documents\DocumentStorage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Alteração de nome, tipo e validade de um documento. O arquivo não muda por aqui (não há envio de arquivo no MCP).
 * Prévia primeiro; grava só com confirm_action.
 */
class UpdateDocumentTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'update_document';
    }

    public function description(): string
    {
        return 'Prévia da alteração de nome, tipo ou validade de um documento (uuid de list_documents). O arquivo não muda por aqui. '
            .'Validade AAAA-MM-DD; vazio apaga. Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'document' => ['type' => 'string', 'description' => 'uuid do documento.'],
                'name' => ['type' => 'string', 'maxLength' => 190],
                'type' => ['type' => 'string', 'enum' => array_map(fn (DocumentType $t) => $t->value, DocumentType::cases())],
                'valid_until' => ['type' => 'string', 'description' => 'Validade, AAAA-MM-DD. Vazio apaga.'],
            ],
            'required' => ['document'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['documents.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['document' => ['required', 'uuid']])->validate()['document'];
        $document = $this->document($uuid);

        $changes = [];
        if (array_key_exists('name', $args)) {
            $changes['name'] = is_string($args['name']) ? trim($args['name']) : '';
        }
        if (array_key_exists('type', $args)) {
            $changes['type'] = $args['type'];
        }
        if (array_key_exists('valid_until', $args)) {
            $changes['valid_until'] = is_string($args['valid_until']) && trim($args['valid_until']) !== '' ? trim($args['valid_until']) : null;
        }

        if ($changes === []) {
            throw ValidationException::withMessages(['document' => 'Informe ao menos um campo para alterar.']);
        }

        $allowedTypes = $document->tender_id === null
            ? array_map(fn (DocumentType $t) => $t->value, DocumentType::general())
            : array_map(fn (DocumentType $t) => $t->value, array_filter(DocumentType::cases(), fn (DocumentType $t) => ! in_array($t, DocumentType::general(), true)));

        $data = Validator::make($changes, [
            'name' => ['sometimes', 'required', 'string', 'max:190'],
            'type' => ['sometimes', 'required', 'in:'.implode(',', $allowedTypes)],
            'valid_until' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ])->validate();

        return ['document' => $document->uuid, 'changes' => $data];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $document = $this->document($prepared['document']);
        $changes = $prepared['changes'];

        $data = [
            'name' => $changes['name'] ?? $document->name,
            'type' => $changes['type'] ?? $document->type?->value,
            'valid_until' => array_key_exists('valid_until', $changes) ? $changes['valid_until'] : $document->valid_until?->toDateString(),
        ];

        app(DocumentStorage::class)->update($document, $data, null);

        return ['data' => ['uuid' => $document->uuid, 'name' => $data['name']], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Documento da empresa do token; outro retorna "não encontrado". */
    private function document(string $uuid): Document
    {
        return Document::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['document' => 'Documento não encontrado.']);
    }
}

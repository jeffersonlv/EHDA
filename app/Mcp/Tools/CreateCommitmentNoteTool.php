<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\PostSale\CommitmentNoteService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateCommitmentNoteTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'create_commitment_note';
    }

    public function description(): string
    {
        return 'Prévia de uma nota de empenho de um edital (pelo uuid do edital), com os itens adjudicados, quantidade e preço unitário com ponto decimal. Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'tender' => ['type' => 'string', 'description' => 'uuid do edital.'],
                'number' => ['type' => 'string', 'maxLength' => 40],
                'issued_at' => ['type' => 'string', 'description' => 'Data de emissão, AAAA-MM-DD.'],
                'items' => [
                    'type' => 'array',
                    'maxItems' => 300,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'tender_item' => ['type' => 'string', 'description' => 'uuid do item do edital.'],
                            'quantity' => ['type' => 'string', 'description' => 'Quantidade, ex.: "10.000".'],
                            'unit_price' => ['type' => 'string', 'description' => 'Preço unitário, ex.: "11.80".'],
                        ],
                        'required' => ['tender_item', 'quantity', 'unit_price'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['tender', 'number', 'issued_at', 'items'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['post_sale.create'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $data = Validator::make($args, [
            'tender' => ['required', 'string', 'uuid'],
            'number' => ['required', 'string', 'max:40'],
            'issued_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.tender_item' => ['required', 'string', 'uuid'],
            'items.*.quantity' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,3})?$/'],
            'items.*.unit_price' => ['required', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
        ])->validate();

        $tender = $this->tender($data['tender']);

        // Cada item precisa pertencer a este edital: item de outro edital não entra na nota.
        $uuids = collect($data['items'])->pluck('tender_item')->unique()->values();
        $found = TenderItem::query()->where('tender_id', $tender->getKey())->whereIn('uuid', $uuids)->count();

        if ($found !== $uuids->count()) {
            throw ValidationException::withMessages(['items' => 'Algum item não pertence a este edital.']);
        }

        return [
            'tender' => $tender->uuid,
            'number' => trim($data['number']),
            'issued_at' => $data['issued_at'],
            'items' => array_values($data['items']),
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $tender = $this->tender($prepared['tender']);

        [$note, $warnings] = app(CommitmentNoteService::class)->save($tender, null, [
            'number' => $prepared['number'],
            'issued_at' => $prepared['issued_at'],
            'items' => $prepared['items'],
        ], $user);

        return ['data' => ['uuid' => $note->uuid, 'number' => $note->number, 'warnings' => $warnings], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    private function tender(string $uuid): Tender
    {
        return Tender::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['tender' => 'Edital não encontrado.']);
    }
}

<?php

namespace App\Mcp\Tools;

use App\Models\CommitmentNote;
use App\Models\Company;
use App\Models\User;
use App\Services\PostSale\CommitmentNoteService;
use App\Support\BrazilianNumber;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Correção de nota de empenho: número, data de emissão e itens (quantidade e preço unitário). Os itens enviados
 * substituem os atuais, como na tela; itens sem envio saem da nota. Mesmas regras do CommitmentNoteService
 * (limites de quantidade, valor e posição). Prévia primeiro; grava só com confirm_action.
 */
class UpdateCommitmentNoteTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'update_commitment_note';
    }

    public function description(): string
    {
        return 'Prévia da correção de uma nota de empenho (uuid da nota). Envie número, data e a lista completa de itens: '
            .'tender_item (uuid do item do edital), quantity (ex.: "2.500") e unit_price (ex.: "17.90"). Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'commitment_note' => ['type' => 'string', 'description' => 'uuid da nota de empenho.'],
                'number' => ['type' => 'string', 'maxLength' => 40],
                'issued_at' => ['type' => 'string', 'description' => 'Data de emissão, AAAA-MM-DD.'],
                'items' => [
                    'type' => 'array', 'minItems' => 1, 'maxItems' => 300,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'tender_item' => ['type' => 'string'],
                            'quantity' => ['type' => 'string'],
                            'unit_price' => ['type' => 'string'],
                        ],
                        'required' => ['tender_item', 'quantity', 'unit_price'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['commitment_note', 'number', 'issued_at', 'items'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['post_sale.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $data = Validator::make($args, [
            'commitment_note' => ['required', 'uuid'],
            'number' => ['required', 'string', 'max:40'],
            'issued_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.tender_item' => ['required', 'uuid', 'distinct'],
            'items.*.quantity' => ['required', 'string'],
            'items.*.unit_price' => ['required', 'string'],
        ])->validate();

        $note = $this->note($data['commitment_note']);

        $items = array_map(fn (array $row) => [
            'tender_item' => $row['tender_item'],
            'quantity' => BrazilianNumber::parse((string) $row['quantity']),
            'unit_price' => BrazilianNumber::parse((string) $row['unit_price']),
        ], $data['items']);

        foreach ($items as $index => $row) {
            if (! preg_match('/^\d{1,9}(\.\d{1,3})?$/', $row['quantity']) || (float) $row['quantity'] <= 0) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => 'Quantidade inválida.']);
            }
            if (! preg_match('/^\d{1,8}(\.\d{1,2})?$/', $row['unit_price']) || (float) $row['unit_price'] <= 0) {
                throw ValidationException::withMessages(["items.{$index}.unit_price" => 'Preço unitário inválido.']);
            }
        }

        return [
            'commitment_note' => $note->uuid,
            'number' => trim($data['number']),
            'issued_at' => $data['issued_at'],
            'items' => $items,
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $note = $this->note($prepared['commitment_note']);
        $tender = $note->tender()->firstOrFail();

        app(CommitmentNoteService::class)->save($tender, $note, [
            'number' => $prepared['number'],
            'issued_at' => $prepared['issued_at'],
            'items' => $prepared['items'],
        ], $user);

        return ['data' => ['uuid' => $note->uuid, 'number' => $prepared['number']], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Nota de empenho da empresa do token; outra retorna "não encontrada". */
    private function note(string $uuid): CommitmentNote
    {
        return CommitmentNote::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['commitment_note' => 'Nota de empenho não encontrada.']);
    }
}

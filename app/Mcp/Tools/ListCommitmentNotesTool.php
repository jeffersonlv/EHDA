<?php

namespace App\Mcp\Tools;

use App\Models\CommitmentNote;
use App\Models\Company;
use App\Models\Tender;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ListCommitmentNotesTool extends BaseTool
{
    public function name(): string
    {
        return 'list_commitment_notes';
    }

    public function description(): string
    {
        return 'Lista as notas de empenho de um edital (pelo uuid de list_tenders): número, data, valor, quantidade de itens e a nota fiscal, se houver.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'tender' => ['type' => 'string', 'description' => 'uuid do edital.'],
            ],
            'required' => ['tender'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['post_sale.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['tender' => ['required', 'string', 'uuid']])->validate()['tender'];

        $tender = Tender::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['tender' => 'Edital não encontrado.']);

        $notes = CommitmentNote::query()
            ->where('tender_id', $tender->getKey())
            ->with('invoice')
            ->withCount('items')
            ->orderBy('issued_at')->orderBy('id')
            ->get();

        return ['data' => [
            'tender' => $tender->uuid,
            'commitment_notes' => $notes->map(fn (CommitmentNote $note) => [
                'uuid' => $note->uuid,
                'number' => $note->number,
                'issued_at' => $note->issued_at?->toDateString(),
                'amount' => number_format((float) $note->amount, 2, '.', ''),
                'items' => $note->items_count,
                'invoice' => $note->invoice ? [
                    'number' => $note->invoice->number,
                    'issued_at' => $note->invoice->issued_at?->toDateString(),
                    'amount' => number_format((float) $note->invoice->amount, 2, '.', ''),
                ] : null,
            ])->values()->all(),
        ], 'rows' => $notes->count()];
    }
}

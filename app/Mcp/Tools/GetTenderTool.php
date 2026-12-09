<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Tender;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class GetTenderTool extends BaseTool
{
    public function name(): string
    {
        return 'get_tender';
    }

    public function description(): string
    {
        return 'Mostra um edital pelo uuid, com os itens e o preço de referência de cada um.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['uuid' => ['type' => 'string', 'description' => 'uuid do edital, como vem em list_tenders.']],
            'required' => ['uuid'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['tenders.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        $uuid = $args['uuid'] ?? null;

        if (! is_string($uuid) || preg_match('/^[0-9a-f-]{36}$/i', $uuid) !== 1) {
            throw ValidationException::withMessages(['uuid' => 'uuid inválido.']);
        }

        // Outra empresa cai no mesmo "não encontrado" (A04c §3 item 2): o escopo da empresa já filtra.
        $tender = Tender::query()->with(['publicBody', 'items'])->where('uuid', $uuid)->first();

        if ($tender === null) {
            throw ValidationException::withMessages(['uuid' => 'Edital não encontrado.']);
        }

        $items = $tender->items->sortBy('number')->values()->map(fn ($item) => [
            'uuid' => $item->uuid,
            'number' => $item->number,
            'unit' => $item->unit,
            'quantity' => (string) $item->quantity,
            'reference_price' => $item->reference_price === null ? null : (string) $item->reference_price,
            'result' => $item->result?->value,
        ])->all();

        return [
            'data' => [
                'uuid' => $tender->uuid,
                'number' => $tender->number,
                'uasg' => $tender->uasg,
                'public_body' => $tender->publicBody?->name,
                'object' => $tender->object,
                'session_at' => $this->iso($tender->session_at, $company),
                'status' => $tender->status?->value,
                'items' => $items,
            ],
            'rows' => 1 + count($items),
        ];
    }
}

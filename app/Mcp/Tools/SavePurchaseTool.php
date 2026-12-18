<?php

namespace App\Mcp\Tools;

use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PostSale\PurchaseService;
use App\Support\BrazilianNumber;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Compra de um item da nota de empenho: cria ou corrige fornecedor, orçamento escolhido, data, preço unitário,
 * frete, prazo e imposto estimado. Mesma regra da tela (PurchaseService). Tem valor de compra: exige Financeiro.
 * Prévia primeiro; grava só com confirm_action.
 */
class SavePurchaseTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'save_purchase';
    }

    public function description(): string
    {
        return 'Prévia da compra de um item da nota de empenho (uuid do item): cria ou corrige fornecedor, orçamento (opcional), data, preço unitário, frete, prazo e imposto estimado. '
            .'Valores com ponto decimal, ex.: "17.90". Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'commitment_note_item' => ['type' => 'string', 'description' => 'uuid do item da nota de empenho.'],
                'supplier' => ['type' => 'string', 'description' => 'uuid do fornecedor.'],
                'quote' => ['type' => 'string', 'description' => 'uuid do orçamento usado, opcional.'],
                'purchased_at' => ['type' => 'string', 'description' => 'Data da compra, AAAA-MM-DD.'],
                'unit_cost' => ['type' => 'string', 'description' => 'Preço unitário de compra, ex.: "17.90".'],
                'freight' => ['type' => 'string', 'description' => 'Frete, ex.: "0.00".'],
                'delivery_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 999],
                'estimated_tax_pct' => ['type' => 'string', 'description' => 'Imposto estimado em %, ex.: "6.5". Opcional.'],
            ],
            'required' => ['commitment_note_item', 'supplier', 'purchased_at', 'unit_cost', 'freight'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['post_sale.create', 'post_sale.update', 'financials.view'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        foreach (['unit_cost', 'freight', 'estimated_tax_pct'] as $field) {
            if (is_string($args[$field] ?? null)) {
                $args[$field] = BrazilianNumber::parse($args[$field]);
            }
        }

        $data = Validator::make($args, [
            'commitment_note_item' => ['required', 'uuid'],
            'supplier' => ['required', 'uuid'],
            'quote' => ['nullable', 'uuid'],
            'purchased_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'unit_cost' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'freight' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'delivery_days' => ['nullable', 'integer', 'min:0', 'max:999'],
            'estimated_tax_pct' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
        ])->validate();

        $line = CommitmentNoteItem::query()->where('uuid', $data['commitment_note_item'])->first()
            ?? throw ValidationException::withMessages(['commitment_note_item' => 'Item de nota de empenho não encontrado.']);

        Supplier::query()->where('uuid', $data['supplier'])->first()
            ?? throw ValidationException::withMessages(['supplier' => 'Fornecedor não encontrado nesta empresa.']);

        if (isset($data['quote']) && Quote::query()->where('uuid', $data['quote'])->doesntExist()) {
            throw ValidationException::withMessages(['quote' => 'Orçamento não encontrado nesta empresa.']);
        }

        return [
            'commitment_note_item' => $line->uuid,
            'supplier' => $data['supplier'],
            'quote' => $data['quote'] ?? null,
            'purchased_at' => $data['purchased_at'],
            'unit_cost' => (string) $data['unit_cost'],
            'freight' => (string) $data['freight'],
            'delivery_days' => isset($data['delivery_days']) ? (int) $data['delivery_days'] : null,
            'estimated_tax_pct' => isset($data['estimated_tax_pct']) ? (string) $data['estimated_tax_pct'] : null,
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $line = CommitmentNoteItem::query()->where('uuid', $prepared['commitment_note_item'])->firstOrFail();

        $purchase = app(PurchaseService::class)->save($line, [
            'supplier' => $prepared['supplier'],
            'quote' => $prepared['quote'],
            'purchased_at' => $prepared['purchased_at'],
            'unit_cost' => $prepared['unit_cost'],
            'freight' => $prepared['freight'],
            'delivery_days' => $prepared['delivery_days'],
            'estimated_tax_pct' => $prepared['estimated_tax_pct'],
        ], $user);

        return ['data' => ['uuid' => $purchase->uuid], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }
}

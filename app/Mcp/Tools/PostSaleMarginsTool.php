<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Tender;
use App\Models\User;
use App\Services\PostSale\PostSaleReport;
use App\Support\Money;
use App\Support\PostSale\PostSaleVisibility;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Margens do pós-venda de um edital (A04c §2): por item de empenho e consolidada. Exige "Financeiro" (Ver)
 * e o Ver do pós-venda. Sem os dois, a ferramenta nem responde.
 */
class PostSaleMarginsTool extends BaseTool
{
    public function name(): string
    {
        return 'post_sale_margins';
    }

    public function description(): string
    {
        return 'Margens do pós-venda de um edital: para cada item de empenho, valor de venda, custo e margem; e a margem consolidada. Só para quem tem permissão financeira.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['tender' => ['type' => 'string', 'description' => 'uuid do edital.']],
            'required' => ['tender'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['post_sale.view', 'financials.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        $data = Validator::make($args, ['tender' => ['required', 'string', 'uuid']])->validate();

        $tender = Tender::query()->where('uuid', $data['tender'])->first()
            ?? throw ValidationException::withMessages(['tender' => 'Edital não encontrado.']);

        $report = PostSaleReport::for($tender, PostSaleVisibility::for($user));

        $lines = [];

        foreach ($report->lines as [$note, $line]) {
            $margin = $report->margins[$line->getKey()] ?? null;

            $lines[] = [
                'note_number' => $note->number,
                'item_number' => $line->tenderItem?->number,
                'quantity' => (string) $line->quantity,
                'sale_total' => $margin === null ? null : Money::fromCents($margin->saleCents),
                'cost_total' => $margin === null ? null : Money::fromCents($margin->costCents),
                'gross_margin_pct' => $margin === null ? null : Money::formatPercent($margin->grossMarginBp),
                'taxed_margin_pct' => $margin?->taxedMarginBp === null || $margin === null ? null : Money::formatPercent($margin->taxedMarginBp),
            ];
        }

        $c = $report->consolidated;

        $consolidated = $c === null ? null : [
            'items' => $c->totalItems,
            'gross_margin_pct' => $c->grossMarginBp === null ? null : Money::formatPercent($c->grossMarginBp),
            'calculated_margin_pct' => $c->calculatedMarginBp === null ? null : Money::formatPercent($c->calculatedMarginBp),
        ];

        return [
            'data' => ['tender' => $tender->uuid, 'lines' => $lines, 'consolidated' => $consolidated],
            'rows' => count($lines),
        ];
    }
}

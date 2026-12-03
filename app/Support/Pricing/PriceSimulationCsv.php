<?php

namespace App\Support\Pricing;

use App\Models\Company;
use App\Models\PriceSimulation;
use App\Support\CsvNumber;
use App\Support\Money;

/**
 * Colunas e linhas do CSV de simulações (M4, 3.7): vírgula decimal sem milhar (D10 do M3). Colunas de
 * orçamento/edital só com o "Ver" do módulo; as de margem líquida exigem financials.export.
 */
final class PriceSimulationCsv
{
    /**
     * @return list<string>
     */
    public static function columns(SimulationVisibility $see): array
    {
        return array_values(array_filter([
            'simulation', 'origin',
            $see->quotes ? 'quote' : null, $see->quotes ? 'supplier' : null,
            $see->tenders ? 'tender' : null, $see->tenders ? 'item' : null,
            'product', 'quantity', 'cost', 'freight', 'tax', 'margin', 'final_price', 'final_total', 'reference',
            $see->marginsExport ? 'net_margin' : null, $see->marginsExport ? 'net_margin_pct' : null, $see->marginsExport ? 'net_margin_total' : null,
            'verdict', 'saved_at', 'saved_by',
        ]));
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function header(array $columns): array
    {
        return array_map(fn (string $c) => __('price_simulations.export.'.$c), $columns);
    }

    /**
     * @param  list<string>  $columns
     * @return list<mixed>
     */
    public static function row(PriceSimulation $s, array $columns, Company $company, SimulationVisibility $see): array
    {
        // REV10-02: valor gravado fora da faixa (ex.: frete convertido) nunca derruba o CSV: resultados vazios.
        $result = $s->tryResult();
        $money = fn (int|float|null $cents) => $cents === null || is_float($cents) ? null : str_replace('.', ',', Money::fromCents($cents));
        // REV7-04: CSV sempre sem milhar (vírgula decimal), igual às demais colunas e aos outros CSVs.
        $plain = fn (string $decimal, bool $trim = false) => str_replace('.', ',', $trim && str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal);
        $quote = $s->relationLoaded('quote') ? $s->quote : null;
        $item = $s->relationLoaded('tenderItem') ? $s->tenderItem : null;

        $values = [
            'simulation' => $s->label($see),
            'origin' => __('price_simulations.origins.'.$s->origin()),
            'quote' => $quote?->code(),
            'supplier' => $quote?->relationLoaded('supplier') ? $quote->supplier->name : null,
            'tender' => $item?->tender->number,
            'item' => $item?->number,
            'product' => $s->relationLoaded('product') ? $s->product?->name : null,
            'quantity' => $plain((string) $s->quantity, true),
            'cost' => $plain((string) $s->cost),
            'freight' => $plain((string) $s->freight),
            'tax' => $plain((string) $s->tax_pct),
            'margin' => $plain((string) $s->margin_pct),
            'final_price' => ($result === null ? $plain((string) $s->final_price) : $money($result->finalCents)),
            'final_total' => $money($result?->finalTotalCents),
            'reference' => $s->reference_price === null ? null : $plain((string) $s->reference_price),
            'net_margin' => CsvNumber::of($money($result?->netMarginCents)),
            'net_margin_pct' => $result?->netMarginBp === null ? null : CsvNumber::of(rtrim(Money::formatPercent($result->netMarginBp), '%')),
            'net_margin_total' => CsvNumber::of($money($result?->netMarginTotalCents)),
            'verdict' => $s->verdict()?->label() ?? __('price_simulations.no_verdict'),
            'saved_at' => $s->created_at->setTimezone($company->timezone())->format(__('app.formats.date').' H:i'),
            'saved_by' => $s->relationLoaded('creator') ? $s->creator?->name : null,
        ];

        return array_map(fn (string $c) => $values[$c], $columns);
    }
}

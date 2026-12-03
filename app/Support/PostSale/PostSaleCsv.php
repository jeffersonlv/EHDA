<?php

namespace App\Support\PostSale;

use App\Models\Tender;
use App\Services\PostSale\PostSaleReport;
use App\Support\CsvNumber;
use App\Support\Money;

/**
 * Colunas e linhas do CSV do pós-venda (M5 3.7, A03a): vírgula decimal sem milhar. Uma linha por item de empenho;
 * item vencido ainda sem empenho sai com as colunas de empenho em branco. Fornecedor, orçamento e produto só com o
 * "Ver" do módulo de origem; valor de compra, tributo e margens só com "Margens" (ver e exportar). Margem vazia = em branco, nunca 0.
 */
final class PostSaleCsv
{
    public static function withFinancials(PostSaleVisibility $see): bool
    {
        return $see->financials && $see->financialsExport;
    }

    /**
     * @return list<string>
     */
    public static function columns(PostSaleVisibility $see): array
    {
        $money = self::withFinancials($see);

        return array_values(array_filter([
            'tender', 'note', 'note_date', 'item', $see->products ? 'product' : null, 'result', 'position', 'quantity', 'unit_price', 'sale',
            $see->suppliers ? 'supplier' : null, $see->quotes ? 'quote' : null,
            'purchased_at', 'delivery_days', 'delivery_due_at',
            ...($money ? ['unit_cost', 'freight', 'cost', 'gross', 'gross_pct', 'estimated_tax_pct', 'calculated', 'calculated_pct'] : []),
            'invoice', 'invoice_date',
            ...($money ? ['actual_tax_pct', 'taxed', 'taxed_pct', 'delta', 'delta_pp'] : []),
        ]));
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function header(array $columns): array
    {
        return array_map(fn (string $c) => __('post_sale.export.'.$c), $columns);
    }

    /**
     * @param  list<string>  $columns
     * @return list<list<mixed>>
     */
    public static function rows(PostSaleReport $report, Tender $tender, array $columns, PostSaleVisibility $see): array
    {
        $byItem = $report->lines->groupBy(fn ($pair) => $pair[1]->tender_item_id);
        $rows = [];

        foreach ($tender->items->filter->isWon()->sortBy('number') as $item) {
            $pairs = $byItem->get($item->getKey()) ?? collect([null]);

            foreach ($pairs as $pair) {
                $note = $pair === null ? null : $pair[0];
                $line = $pair === null ? null : $pair[1];
                $values = self::values($tender, $item, $note, $line, $line === null ? null : ($report->margins[$line->getKey()] ?? null), $see);
                $rows[] = array_map(fn (string $c) => $values[$c], $columns);
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private static function values($tender, $item, $note, $line, ?ItemMargin $m, PostSaleVisibility $see): array
    {
        $money = fn (?int $cents) => $cents === null ? null : str_replace('.', ',', Money::fromCents($cents));
        $number = fn (?int $cents) => CsvNumber::of($money($cents));
        $pct = fn (?int $bp) => $bp === null ? null : CsvNumber::of(rtrim(Money::formatPercent($bp), '%'));
        $plain = fn (mixed $decimal) => $decimal === null ? null : str_replace('.', ',', (string) $decimal);
        $purchase = $line?->purchase;
        $invoice = $note?->invoice;
        $invoiceItem = $line?->invoiceItem;
        $date = fn ($d) => $d?->format(__('app.formats.date'));

        return [
            'tender' => $tender->number,
            'note' => $note?->number,
            'note_date' => $date($note?->issued_at),
            'item' => $item->number,
            'product' => $item->product?->name,
            'result' => $item->result->label(),
            'position' => $item->position,
            'quantity' => $line === null ? null : str_replace('.', ',', rtrim(rtrim((string) $line->quantity, '0'), '.')),
            'unit_price' => $plain($line?->unit_price),
            'sale' => $money($line?->saleCents()),
            'supplier' => $purchase?->supplier?->name,
            'quote' => $purchase?->quote?->code(),
            'purchased_at' => $date($purchase?->purchased_at),
            'delivery_days' => $purchase?->delivery_days,
            'delivery_due_at' => $date($purchase?->delivery_due_at),
            'unit_cost' => $plain($purchase?->unit_cost),
            'freight' => $plain($purchase?->freight),
            'cost' => $number($m?->costCents),
            'gross' => $number($m?->grossMarginCents),
            'gross_pct' => $pct($m?->grossMarginBp),
            'estimated_tax_pct' => $plain($purchase?->estimated_tax_pct),
            'calculated' => $number($m?->calculatedMarginCents),
            'calculated_pct' => $pct($m?->calculatedMarginBp),
            'invoice' => $invoice?->number,
            'invoice_date' => $date($invoice?->issued_at),
            'actual_tax_pct' => $plain($invoiceItem?->tax_pct),
            'taxed' => $number($m?->taxedMarginCents),
            'taxed_pct' => $pct($m?->taxedMarginBp),
            'delta' => $number($m?->deltaCents),
            'delta_pp' => $pct($m?->deltaBp),
        ];
    }
}

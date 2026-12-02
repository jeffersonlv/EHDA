<?php

namespace App\Support\Quotes;

use App\Models\Company;
use App\Models\Quote;
use App\Support\Money;

/**
 * Colunas e linhas do CSV de orçamentos (plano 3.7): vírgula decimal sem milhar (D10), e colunas
 * de outro módulo só com o "Ver" dele (regra do M1, SEC1-01): fornecedores (contato) e editais.
 */
final class QuoteCsv
{
    /**
     * @return list<string>
     */
    public static function listColumns(QuoteVisibility $see): array
    {
        return array_values(array_filter([
            'code', 'product', 'unit', 'reference_quantity', 'supplier',
            $see->suppliers ? 'contact' : null, $see->suppliers ? 'phone' : null, $see->suppliers ? 'email' : null,
            $see->tenders ? 'tender' : null, $see->tenders ? 'item' : null,
            'requested_at', 'status', 'target_price', 'price', 'lead_time', 'freight', 'tax', 'total',
            'answered_at', 'response_days', 'valid_until', 'attachment', 'requested_by',
        ]));
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function header(array $columns): array
    {
        return array_map(fn (string $c) => __('quotes.export.'.$c), $columns);
    }

    /**
     * @param  list<string>  $columns
     * @return list<mixed>
     */
    public static function row(Quote $q, array $columns, Company $company): array
    {
        $date = fn ($d) => $d?->format(__('app.formats.date'));
        $total = $q->totalCostCents((string) $q->reference_quantity);
        // Relações de outros módulos só existem carregadas quando o usuário pode vê-las (sem lazy loading).
        $contact = $q->relationLoaded('contact') ? $q->contact : null;
        $item = $q->relationLoaded('tenderItem') ? $q->tenderItem : null;

        $values = [
            'code' => $q->code(),
            'product' => $q->product->name,
            'unit' => $q->unit,
            'reference_quantity' => self::quantity((string) $q->reference_quantity),
            'supplier' => $q->supplier->name,
            'contact' => $contact?->name,
            'phone' => $contact?->displayPhone(),
            'email' => $contact?->email,
            'tender' => $item?->tender?->number,
            'item' => $item?->number,
            'requested_at' => $date($q->requested_at),
            'status' => $q->status->label(),
            'target_price' => self::money($q->target_price),
            'price' => self::money($q->price),
            'lead_time' => $q->lead_time_days,
            'freight' => self::money($q->freight),
            'tax' => $q->tax_pct === null ? null : str_replace('.', ',', (string) $q->tax_pct),
            'total' => $total === null ? null : self::money(Money::fromCents($total)),
            'answered_at' => $date($q->answered_at),
            'response_days' => $q->response_days,
            'valid_until' => $date($q->valid_until),
            'attachment' => __($q->hasAttachment() ? 'quotes.yes' : 'quotes.no'),
            'requested_by' => $q->requester?->name,
        ];

        return array_map(fn (string $c) => $values[$c], $columns);
    }

    public static function money(?string $decimal): ?string
    {
        return $decimal === null ? null : str_replace('.', ',', $decimal);
    }

    /**
     * "400.000" → "400"; "12.500" → "12,5".
     */
    public static function quantity(string $quantity): string
    {
        [$int, $frac] = array_pad(explode('.', $quantity), 2, '');
        $frac = rtrim($frac, '0');

        return $int.($frac === '' ? '' : ','.$frac);
    }
}

<?php

namespace App\Services\PostSale;

use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Tender;
use App\Support\PostSale\ConsolidatedMargin;
use App\Support\PostSale\ItemMargin;
use App\Support\PostSale\MarginCalculator;
use App\Support\PostSale\PostSaleVisibility;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Dados do pós-venda de um edital, montados de uma vez com eager load (sem N+1) para a tela e para o CSV (A03a, 3.7).
 * Margens só são calculadas para quem vê "Margens"; sem isso nem o tributo real da NF é lido para cálculo.
 */
final class PostSaleReport
{
    /**
     * @param  Collection<int, array{0: CommitmentNote, 1: CommitmentNoteItem}>  $lines  (nota, linha) na ordem do empenho
     * @param  array<int, ?ItemMargin>  $margins  id da linha → margem (vazio sem "Margens")
     */
    public function __construct(
        public readonly Collection $lines,
        public readonly array $margins,
        public readonly ?ConsolidatedMargin $consolidated,
    ) {}

    public static function for(Tender $tender, PostSaleVisibility $see): self
    {
        $tender->load(['publicBody', 'items.product', 'commitmentNotes.invoice', 'commitmentNotes.items.purchase', 'commitmentNotes.items.invoiceItem']);

        // Nomes de fornecedor/orçamento só entram na consulta de quem vê o módulo de origem (3.6).
        $relations = array_keys(array_filter(['supplier:id,name' => $see->suppliers, 'quote:id,number' => $see->quotes]));
        EloquentCollection::make($tender->commitmentNotes->flatMap->items->pluck('purchase')->filter()->values()->all())->load($relations);

        $lines = $tender->commitmentNotes->flatMap(fn ($note) => $note->items->map(fn ($line) => [$note, $line]))->values();
        $margins = [];

        if ($see->financials) {
            foreach ($lines as [, $line]) {
                $margins[$line->getKey()] = $line->purchase?->margin($line, $line->invoiceItem?->tax_pct === null ? null : (string) $line->invoiceItem->tax_pct);
            }
        }

        return new self(
            $lines,
            $margins,
            $see->financials ? MarginCalculator::consolidate($lines->map(fn ($pair) => $margins[$pair[1]->getKey()] ?? null)->values()->all()) : null,
        );
    }
}

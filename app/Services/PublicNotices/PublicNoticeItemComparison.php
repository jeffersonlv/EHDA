<?php

namespace App\Services\PublicNotices;

use App\Models\Pncp\PublicNoticeItem;
use Illuminate\Support\Collection;

/**
 * Compara os itens guardados localmente com os itens lidos agora do PNCP (sem gravar nada).
 * Quantidade e preço são comparados como número; texto, sem espaços nas pontas.
 */
class PublicNoticeItemComparison
{
    private const FIELDS = ['description', 'quantity', 'unit', 'estimated_unit_price'];

    /**
     * @param  Collection<int, PublicNoticeItem>  $stored
     * @param  list<array<string, mixed>>  $live
     * @return array{added: list<array<string, mixed>>, removed: list<array<string, mixed>>, changed: list<array{number: int, fields: list<string>, stored: array<string, mixed>, live: array<string, mixed>}>, upToDate: bool}
     */
    public function compare(Collection $stored, array $live): array
    {
        $storedByNumber = $stored->keyBy(fn ($item) => (int) $item->number);
        $liveByNumber = collect($live)->keyBy(fn (array $item) => (int) $item['number']);

        $added = $liveByNumber->diffKeys($storedByNumber)->values()->all();
        $removed = $storedByNumber->diffKeys($liveByNumber)
            ->map(fn ($item) => $this->normalize($item->toArray()))
            ->values()
            ->all();

        $changed = [];

        foreach ($storedByNumber->intersectByKeys($liveByNumber) as $number => $item) {
            $local = $this->normalize($item->toArray());
            $remote = $this->normalize($liveByNumber[$number]);
            $fields = array_values(array_filter(self::FIELDS, fn (string $f) => $local[$f] !== $remote[$f]));

            if ($fields !== []) {
                $changed[] = ['number' => (int) $number, 'fields' => $fields, 'stored' => $local, 'live' => $remote];
            }
        }

        return [
            'added' => $added,
            'removed' => $removed,
            'changed' => $changed,
            'upToDate' => $added === [] && $removed === [] && $changed === [],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function normalize(array $item): array
    {
        return [
            'number' => (int) $item['number'],
            'description' => trim((string) ($item['description'] ?? '')),
            'quantity' => isset($item['quantity']) && is_numeric($item['quantity']) ? round((float) $item['quantity'], 3) : null,
            'unit' => trim((string) ($item['unit'] ?? '')),
            'estimated_unit_price' => isset($item['estimated_unit_price']) && is_numeric($item['estimated_unit_price'])
                ? round((float) $item['estimated_unit_price'], 4) : null,
        ];
    }
}

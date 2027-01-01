<?php

namespace App\Services\PublicNotices;

use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Compara os itens guardados localmente com os itens lidos agora do PNCP (sem gravar nada).
 * Quantidade e preço são comparados como número; texto, sem espaços nas pontas.
 */
class PublicNoticeItemComparison
{
    private const FIELDS = ['description', 'quantity', 'unit', 'estimated_unit_price'];

    /** Campos do edital comparados com o PNCP (ADR-0025). Valores são comparados já formatados para a tela. */
    private const NOTICE_FIELDS = [
        'object', 'additional_information', 'org_name', 'unit_code', 'unit_name', 'uf', 'municipality', 'modality_name', 'dispute_mode_name',
        'number', 'estimated_value', 'proposals_open_at', 'proposals_close_at', 'situation', 'source_system', 'source_url',
    ];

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
     * Campos do edital que mudaram no PNCP. Devolve o nome do campo e os dois valores já formatados para a tela.
     *
     * @param  array<string, mixed>  $live  campos vindos de PncpRecordMapper::fields()
     * @return list<array{field: string, stored: ?string, live: ?string}>
     */
    public function compareNotice(PublicNotice $stored, array $live): array
    {
        $changes = [];

        foreach (self::NOTICE_FIELDS as $field) {
            $local = $this->noticeValue($field, $stored->getAttribute($field));
            $remote = $this->noticeValue($field, $live[$field] ?? null);

            if ($local !== $remote) {
                $changes[] = ['field' => $field, 'stored' => $local, 'live' => $remote];
            }
        }

        return $changes;
    }

    private function noticeValue(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (in_array($field, ['proposals_open_at', 'proposals_close_at'], true)) {
            return $value instanceof \DateTimeInterface
                ? CarbonImmutable::instance($value)->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i')
                : null;
        }

        if ($field === 'estimated_value') {
            return is_numeric($value) ? 'R$ '.number_format((float) $value, 2, ',', '.') : null;
        }

        return preg_replace('/\s+/', ' ', trim((string) $value)) ?: null;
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

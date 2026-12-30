<?php

namespace App\Services\PublicNotices;

use App\Models\Pncp\PncpSyncCursor;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Busca de licitações abertas no banco "pncp" (ADR-0023, fase 1).
 *
 * Regra das palavras (prompt A08, 6.2): a licitação aparece quando todas as palavras estão no objeto, ou
 * quando todas estão na descrição de um mesmo item. Ignora acentos e maiúsculas. No MySQL usa FULLTEXT;
 * nos testes (SQLite), LIKE. Esta é a única classe que sabe disso.
 */
class PublicNoticeSearch
{
    private const PER_PAGE = 20;

    private const MAX_WORDS = 6;

    /** @return list<string> palavras normalizadas */
    public static function words(?string $text): array
    {
        $folded = self::fold((string) $text);
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $folded, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_slice($parts, 0, self::MAX_WORDS)));
    }

    public static function fold(string $text): string
    {
        $transliterated = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC')?->transliterate($text) ?? $text;

        return mb_strtolower($transliterated);
    }

    /**
     * @param  array<string, mixed>  $filters  q, uf[], modality[], min_value, max_value, include_unknown, closes_from, closes_to, origin
     */
    public function search(array $filters, CarbonImmutable $now, string $timezone): LengthAwarePaginator
    {
        $words = self::words($filters['q'] ?? null);

        $query = PublicNotice::query()
            ->where('is_valid', true)
            ->where('proposals_close_at', '>', $now->utc());

        if ($words !== []) {
            $query->where(fn (Builder $q) => $this->wordsInObjectOrItem($q, $words));
        }

        if (! empty($filters['uf'])) {
            $query->whereIn('uf', (array) $filters['uf']);
        }

        // Caixas da lista (antes de importar): "pncp" = itens ainda não buscados; "ehda" = itens já buscados.
        // Marcar as duas, ou nenhuma, não filtra.
        $origin = array_unique((array) ($filters['origin'] ?? []));

        if (count($origin) === 1) {
            $origin[0] === 'ehda'
                ? $query->whereNotNull('items_collected_at')
                : $query->whereNull('items_collected_at');
        }

        if (! empty($filters['modality'])) {
            $query->whereIn('modality_code', array_map('intval', (array) $filters['modality']));
        }

        $hasValueFilter = ($filters['min_value'] ?? null) !== null || ($filters['max_value'] ?? null) !== null;

        if ($hasValueFilter) {
            $includeUnknown = (bool) ($filters['include_unknown'] ?? false);

            $query->where(function (Builder $q) use ($filters, $includeUnknown) {
                $q->where(function (Builder $v) use ($filters) {
                    if (($filters['min_value'] ?? null) !== null) {
                        $v->where('estimated_value', '>=', $filters['min_value']);
                    }

                    if (($filters['max_value'] ?? null) !== null) {
                        $v->where('estimated_value', '<=', $filters['max_value']);
                    }
                });

                if ($includeUnknown) {
                    $q->orWhereNull('estimated_value');
                }
            });
        }

        if (! empty($filters['closes_from'])) {
            $query->where('proposals_close_at', '>=', CarbonImmutable::parse($filters['closes_from'], $timezone)->startOfDay()->utc());
        }

        if (! empty($filters['closes_to'])) {
            $query->where('proposals_close_at', '<=', CarbonImmutable::parse($filters['closes_to'], $timezone)->endOfDay()->utc());
        }

        return $query->orderBy('proposals_close_at')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * Item que coincidiu com todas as palavras, para destacar na lista. Null se só o objeto coincidiu.
     *
     * @param  Collection<int, PublicNotice>  $notices
     * @return array<int, PublicNoticeItem> id da licitação => item
     */
    public function matchedItems(Collection $notices, array $words): array
    {
        if ($words === [] || $notices->isEmpty()) {
            return [];
        }

        $matches = [];

        PublicNoticeItem::query()
            ->whereIn('public_notice_id', $notices->pluck('id'))
            ->orderBy('number')
            ->get()
            ->each(function (PublicNoticeItem $item) use ($words, &$matches) {
                if (isset($matches[$item->public_notice_id])) {
                    return;
                }

                $description = self::fold($item->description);

                foreach ($words as $word) {
                    if (! str_contains($description, $word)) {
                        return;
                    }
                }

                $matches[$item->public_notice_id] = $item;
            });

        return $matches;
    }

    /** Data da última coleta bem-sucedida das listas; null se nunca coletou. */
    public function lastUpdatedAt(): ?CarbonImmutable
    {
        $last = PncpSyncCursor::query()->where('key', 'like', 'updates:%')->max('last_success_at');

        return $last ? CarbonImmutable::parse($last, 'UTC') : null;
    }

    private function wordsInObjectOrItem(Builder $q, array $words): void
    {
        $q->where(fn ($object) => $this->allWords($object, $words, 'object'))
            ->orWhereExists(function ($sub) use ($words) {
                $sub->selectRaw('1')
                    ->from('public_notice_items')
                    ->whereColumn('public_notice_items.public_notice_id', 'public_notices.id')
                    ->where(fn ($item) => $this->allWords($item, $words, 'description'));
            });
    }

    /** Aceita o builder do Eloquent e o do Query Builder (subconsulta). */
    private function allWords($query, array $words, string $column): void
    {
        $mysql = DB::connection('pncp')->getDriverName() === 'mysql';

        foreach ($words as $word) {
            if ($mysql && mb_strlen($word) >= 3) {
                $query->whereRaw("MATCH({$column}) AGAINST(? IN BOOLEAN MODE)", ['+'.$word.'*']);
            } else {
                $query->where($column, 'like', '%'.addcslashes($word, '%_\\').'%');
            }
        }
    }
}

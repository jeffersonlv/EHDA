<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use Carbon\CarbonInterface;

abstract class BaseTool implements McpTool
{
    /** @return list<string> */
    public function permissions(): array
    {
        return [];
    }

    /** Quantas linhas por página, respeitando o teto de config/mcp.php. */
    protected function pageSize(array $args): int
    {
        return min(max((int) ($args['per_page'] ?? 20), 1), (int) config('mcp.page_max'));
    }

    protected function page(array $args): int
    {
        return min(max((int) ($args['page'] ?? 1), 1), 10000);
    }

    /** Texto livre do usuário: aparado e limitado. Nunca interpretado pelo servidor. */
    protected function text(mixed $value, int $max = 100): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    protected function iso(?CarbonInterface $date, Company $company): ?string
    {
        return $date?->setTimezone($company->timezone())->toIso8601String();
    }

    /** Monta a resposta paginada: busca uma linha a mais para saber se há próxima página. */
    protected function paged(iterable $rows, int $page, int $size): array
    {
        $items = collect($rows)->values();
        $hasMore = $items->count() > $size;

        return [
            'items' => $items->take($size)->all(),
            'page' => $page,
            'per_page' => $size,
            'next_page' => $hasMore ? $page + 1 : null,
        ];
    }

    /** Escapa curingas do LIKE para a busca ser literal. */
    protected function likeTerm(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }
}

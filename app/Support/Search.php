<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Busca textual com LIKE e binding (OWASP A05).
 *
 * Os curingas digitados (% e _) são escapados com "!" e ESCAPE '!', que funciona igual
 * em MySQL e SQLite (a barra invertida não é escape padrão no SQLite e depende do
 * modo NO_BACKSLASH_ESCAPES no MySQL).
 */
final class Search
{
    public const ESCAPE = '!';

    /**
     * Padrão "%termo%" com %, _ e ! escapados.
     */
    public static function like(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    /**
     * WHERE (col1 LIKE ? ESCAPE '!' OR col2 LIKE ? ...). Colunas vêm do código, nunca do request.
     *
     * @param  list<string>  $columns
     */
    public static function apply(Builder $query, array $columns, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $pattern = self::like($term);

        return $query->where(function (Builder $inner) use ($columns, $pattern) {
            foreach ($columns as $column) {
                $inner->orWhereRaw($inner->getModel()->qualifyColumn($column)." like ? escape '".self::ESCAPE."'", [$pattern]);
            }
        });
    }
}

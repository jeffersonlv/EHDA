<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportação CSV para o Excel pt-BR (D10): BOM UTF-8, separador ";", consulta em
 * blocos (lazy, ADR-0014) e neutralização de fórmulas (CSV injection, OWASP A03).
 */
final class CsvExporter
{
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param  list<string>  $header
     * @param  callable(Model): list<mixed>  $row
     */
    public static function download(string $filename, array $header, Builder $query, callable $row): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $query, $row) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            self::write($out, $header);

            foreach ($query->lazy(500) as $model) {
                self::write($out, $row($model));
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Mesmo formato, a partir de linhas já calculadas (ex.: comparativo).
     *
     * @param  list<string>  $header
     * @param  iterable<list<mixed>>  $rows
     */
    public static function fromIterable(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            self::write($out, $header);

            foreach ($rows as $row) {
                self::write($out, $row);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Célula segura: texto que começa (mesmo depois de espaços) com =, +, -, @, tab ou CR
     * ganha um apóstrofo na frente, e o Excel/LibreOffice o tratam como texto.
     */
    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof CsvNumber) {
            return $value->text;
        }

        $text = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        $start = ltrim($text, ' ');

        if ($start !== '' && in_array($start[0], self::FORMULA_PREFIXES, true)) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * Uma linha CSV (útil nos testes).
     *
     * @param  list<mixed>  $values
     */
    public static function line(array $values): string
    {
        $out = fopen('php://temp', 'w+');
        self::write($out, $values);
        rewind($out);
        $line = (string) stream_get_contents($out);
        fclose($out);

        return $line;
    }

    /**
     * @param  resource  $out
     * @param  list<mixed>  $values
     */
    private static function write($out, array $values): void
    {
        fputcsv($out, array_map(self::cell(...), $values), ';', '"', '');
    }
}

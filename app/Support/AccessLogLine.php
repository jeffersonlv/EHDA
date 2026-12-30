<?php

namespace App\Support;

use DateTimeInterface;

/**
 * Linha do log de acesso da aplicação, no formato "combined" do nginx/Apache.
 *
 * Só caminho (sem query string): tokens e assinaturas de URL nunca entram no log.
 * Funções puras (sem facades) porque o public/deploy.php as usa fora do framework.
 */
final class AccessLogLine
{
    private const PATTERN = '/^(\S+) \S+ \S+ \[([^\]]+)\] "(\S+) (\S+) (\S+)" (\d{3}) (\S+) "([^"]*)" "([^"]*)"$/';

    public static function format(
        string $ip,
        DateTimeInterface $at,
        string $method,
        string $path,
        string $protocol,
        int $status,
        ?int $bytes,
        string $referer,
        string $userAgent,
    ): string {
        return sprintf(
            '%s - - [%s] "%s %s %s" %d %s "%s" "%s"',
            self::clean($ip, 45),
            $at->format('d/M/Y:H:i:s O'),
            self::clean($method, 10),
            str_replace(' ', '%20', self::clean($path, 500)),
            self::clean($protocol, 10),
            $status,
            $bytes === null ? '-' : (string) $bytes,
            self::clean(explode('?', $referer, 2)[0], 300),
            self::clean($userAgent, 300),
        );
    }

    /**
     * Interpreta uma linha gerada por format(). Devolve null se a linha não tiver esse formato.
     *
     * @return array{ip: string, time: string, method: string, path: string, protocol: string, status: int, bytes: string, referer: string, userAgent: string}|null
     */
    public static function parse(string $line): ?array
    {
        if (! preg_match(self::PATTERN, $line, $m)) {
            return null;
        }

        return [
            'ip' => $m[1],
            'time' => $m[2],
            'method' => $m[3],
            'path' => $m[4],
            'protocol' => $m[5],
            'status' => (int) $m[6],
            'bytes' => $m[7],
            'referer' => $m[8],
            'userAgent' => $m[9],
        ];
    }

    /** Tira quebras de linha e aspas (evita quebrar o formato ou forjar linhas no log). */
    public static function clean(string $value, int $max): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $value = str_replace('"', "'", $value);

        return mb_substr(trim($value), 0, $max);
    }
}

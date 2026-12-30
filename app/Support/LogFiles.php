<?php

namespace App\Support;

/**
 * Leitura do fim dos arquivos de log (sem carregar arquivos grandes inteiros na memória).
 * Usado pelo painel de logs do public/deploy.php, fora do framework.
 */
final class LogFiles
{
    /**
     * Últimas $maxLines linhas de $path, em ordem cronológica.
     *
     * @return list<string>
     */
    public static function tail(string $path, int $maxLines): array
    {
        if ($maxLines <= 0 || ! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $size = (int) filesize($path);
        if ($size === 0) {
            return [];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $buffer = '';
        $pos = $size;
        $chunk = 8192;

        while ($pos > 0 && substr_count($buffer, "\n") <= $maxLines) {
            $read = min($chunk, $pos);
            $pos -= $read;
            fseek($handle, $pos);
            $buffer = (string) fread($handle, $read).$buffer;
        }
        fclose($handle);

        $lines = preg_split('/\R/', rtrim($buffer, "\r\n")) ?: [];

        // Se não lemos desde o início, a primeira linha pode estar cortada.
        if ($pos > 0) {
            array_shift($lines);
        }

        return array_slice($lines, -$maxLines);
    }

    /**
     * Últimas $maxLines linhas dos arquivos de $dir que casam com $pattern, do mais recente ao mais antigo.
     *
     * @return list<string>
     */
    public static function newest(string $dir, string $pattern, int $maxLines): array
    {
        $files = glob(rtrim($dir, '/').'/'.$pattern) ?: [];
        usort($files, fn (string $a, string $b) => (int) filemtime($b) <=> (int) filemtime($a));

        $lines = [];
        foreach ($files as $file) {
            $remaining = $maxLines - count($lines);
            if ($remaining <= 0) {
                break;
            }
            $lines = array_merge(self::tail($file, $remaining), $lines);
        }

        return array_slice($lines, -$maxLines);
    }
}

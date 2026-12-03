<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Anexo do pós-venda (A03b): PDF (mesma regra do M2: extensão, finfo e "%PDF-") e, se permitido, XML da nota fiscal
 * (extensão .xml, MIME text/xml ou application/xml, UTF-8/ISO-8859-1 sem BOM nem NUL, bem formado e sem DOCTYPE/ENTITY, que bloqueia
 * entidades externas e "billion laughs"; REV12-02). O tipo vem do CONTEÚDO (detect); nome e MIME do navegador não decidem nada.
 */
class AttachmentFile implements ValidationRule
{
    /**
     * @param  list<string>  $types  'pdf' e/ou 'xml'
     */
    public function __construct(private readonly array $types = ['pdf']) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $value instanceof UploadedFile ? self::detect($value) : null;

        if ($type === null || ! in_array($type, $this->types, true)) {
            $fail($this->types === ['pdf'] ? 'validation.pdf_file' : 'validation.pdf_or_xml_file')->translate();
        }
    }

    /**
     * 'pdf' ou 'xml' quando o upload é válido, dentro do tamanho e tem esse conteúdo; senão null.
     */
    public static function detect(UploadedFile $file): ?string
    {
        if (! $file->isValid()) {
            return null;
        }

        $size = (int) $file->getSize();
        $path = $file->getRealPath();
        $extension = strtolower($file->getClientOriginalExtension());

        if ($size <= 0 || $path === false || ! in_array($extension, ['pdf', 'xml'], true)) {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if ($extension === 'pdf') {
            return $size <= (int) config('ehda.documents.max_kb', 10240) * 1024
                && $mime === 'application/pdf' && (string) file_get_contents($path, false, null, 0, 5) === '%PDF-'
                    ? 'pdf' : null;
        }

        if ($size > (int) config('ehda.documents.xml_max_kb', 2048) * 1024 || ! in_array($mime, ['text/xml', 'application/xml'], true)) {
            return null;
        }

        return self::wellFormedXml((string) file_get_contents($path)) ? 'xml' : null;
    }

    /**
     * XML aceito: UTF-8 ou ISO-8859-1 declarado, sem BOM nem NUL (UTF-16/32 recusados: a checagem de DOCTYPE olha bytes ASCII),
     * sem DOCTYPE (decidido pelo parser, não por regex), com carga de entidades e de rede desligadas.
     */
    private static function wellFormedXml(string $xml): bool
    {
        if (str_contains($xml, "\0") || preg_match('/^(\xEF\xBB\xBF|\xFE\xFF|\xFF\xFE)/', $xml) === 1) {
            return false;
        }

        if (preg_match('/^<\?xml[^>]*\sencoding\s*=\s*["\']([^"\']+)["\']/i', $xml, $m) === 1 && ! in_array(strtoupper($m[1]), ['UTF-8', 'ISO-8859-1'], true)) {
            return false;
        }

        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $xml) === 1) {
            return false;
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $dom = new \DOMDocument;

            return $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) && $dom->doctype === null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}

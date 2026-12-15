<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Arquivo do catálogo do fornecedor: PDF, PNG, JPG, TXT, DOC, DOCX, XLS ou XLSX.
 * A extensão enviada precisa bater com o conteúdo detectado pelo finfo (o nome do navegador não decide nada).
 * DOCX/XLSX são ZIP por dentro, então o finfo pode devolver application/zip; o conteúdo ainda é conferido pela extensão.
 */
class CatalogFile implements ValidationRule
{
    /** Extensão gravada => MIMEs que o libmagic pode devolver para esse conteúdo. */
    private const MIMES = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'txt' => ['text/plain'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ];

    /** Extensões aceitas no envio que equivalem a outra gravada. */
    private const ALIASES = ['jpeg' => 'jpg'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || self::detect($value) === null) {
            $fail('validation.catalog_file')->translate();
        }
    }

    /**
     * Extensão gravada (pdf, png, jpg, txt, doc, docx, xls, xlsx) quando o conteúdo confere; senão null.
     */
    public static function detect(UploadedFile $file): ?string
    {
        if (! $file->isValid()) {
            return null;
        }

        $size = (int) $file->getSize();
        $path = $file->getRealPath();
        $extension = strtolower($file->getClientOriginalExtension());
        $extension = self::ALIASES[$extension] ?? $extension;

        if ($size <= 0 || $size > (int) config('ehda.documents.max_kb', 10240) * 1024 || $path === false || ! isset(self::MIMES[$extension])) {
            return null;
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! in_array($mime, self::MIMES[$extension], true)) {
            return null;
        }

        if ($extension === 'pdf' && (string) file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            return null;
        }

        if ($extension === 'txt' && str_contains((string) file_get_contents($path, false, null, 0, 65536), "\0")) {
            return null;
        }

        return $extension;
    }
}

<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * PDF real (OWASP A06/A08): upload válido, 0 < tamanho ≤ limite, extensão .pdf,
 * MIME detectado pelo conteúdo (finfo) = application/pdf e assinatura "%PDF-" no início.
 * O MIME e o nome enviados pelo navegador não são confiáveis e não decidem nada.
 */
class PdfFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('validation.pdf_file')->translate();

            return;
        }

        $maxBytes = (int) config('ehda.documents.max_kb', 10240) * 1024;
        $size = (int) $value->getSize();
        $path = $value->getRealPath();

        if ($size <= 0 || $size > $maxBytes || $path === false
            || strtolower($value->getClientOriginalExtension()) !== 'pdf'
            || (new \finfo(FILEINFO_MIME_TYPE))->file($path) !== 'application/pdf'
            || (string) file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            $fail('validation.pdf_file')->translate();
        }
    }
}

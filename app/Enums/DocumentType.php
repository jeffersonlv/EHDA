<?php

namespace App\Enums;

/**
 * Tipos de documentação (M1, aprovados na P2). Rótulos em lang/pt_BR/documents.php.
 */
enum DocumentType: string
{
    case TaxCertificate = 'tax_certificate';
    case Legal = 'legal';
    case Financial = 'financial';
    case Technical = 'technical';
    case License = 'license';
    case Other = 'other';

    public function label(): string
    {
        return __('documents.types.'.$this->value);
    }
}

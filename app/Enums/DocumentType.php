<?php

namespace App\Enums;

/**
 * Tipos de documentação (M1, aprovados na P2). Rótulos em lang/pt_BR/documents.php.
 * Notice (Edital) e Proposal (Proposta) são só para documentos específicos de edital (M2, P5):
 * o cadastro de documentos gerais usa general().
 */
enum DocumentType: string
{
    case TaxCertificate = 'tax_certificate';
    case Legal = 'legal';
    case Financial = 'financial';
    case Technical = 'technical';
    case License = 'license';
    case Other = 'other';
    case Notice = 'notice';
    case Proposal = 'proposal';

    /**
     * Tipos oferecidos para documentos gerais (lista do M1).
     *
     * @return list<self>
     */
    public static function general(): array
    {
        return [self::TaxCertificate, self::Legal, self::Financial, self::Technical, self::License, self::Other];
    }

    public function label(): string
    {
        return __('documents.types.'.$this->value);
    }
}

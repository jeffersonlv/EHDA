<?php

namespace App\Enums;

/**
 * Situação do documento, calculada (não gravada) no fuso da empresa (D7):
 * vencido (validade antes de hoje), vencendo (hoje ≤ validade ≤ hoje + dias de alerta), válido.
 */
enum DocumentStatus: string
{
    case Valid = 'valid';
    case Expiring = 'expiring';
    case Expired = 'expired';

    public function label(): string
    {
        return __('documents.status.'.$this->value);
    }

    /**
     * Classe do selo (tokens de status, nunca brand — D10 do M0).
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Valid => 'badge-success',
            self::Expiring => 'badge-warning',
            self::Expired => 'badge-danger',
        };
    }
}

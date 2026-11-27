<?php

namespace App\Exceptions;

use LogicException;

/**
 * Tentativa de agir sobre usuário ou perfil de outra empresa (ADR-0003, SEC-04).
 * Renderizada como 404 (bootstrap/app.php): não revela que o recurso existe.
 */
class CrossCompanyException extends LogicException
{
    public static function make(): self
    {
        return new self('Recurso de outra empresa.');
    }
}

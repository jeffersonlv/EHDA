<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Exclusão recusada pelo DeletionGuard: o registro tem histórico (plano M1, 2.9).
 * bootstrap/app.php devolve à página anterior com o motivo (HTTP 409 em JSON).
 */
class DeletionBlockedException extends RuntimeException
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(public readonly array $reasons)
    {
        parent::__construct(implode(' ', $reasons));
    }
}

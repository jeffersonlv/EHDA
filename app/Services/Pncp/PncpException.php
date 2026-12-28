<?php

namespace App\Services\Pncp;

use RuntimeException;

/**
 * Falha de uma chamada ao PNCP. O tipo decide se a coleta para e entra em espera (ADR-0023).
 */
class PncpException extends RuntimeException
{
    public const RATE_LIMITED = 'rate_limited';

    public const SERVER = 'server';

    public const TIMEOUT = 'timeout';

    public const INVALID = 'invalid';

    public const CLIENT = 'client';

    public function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }

    /** 429, 5xx, timeout e JSON inválido param a execução e entram em espera. */
    public function pausesRun(): bool
    {
        return in_array($this->kind, [self::RATE_LIMITED, self::SERVER, self::TIMEOUT, self::INVALID], true);
    }
}

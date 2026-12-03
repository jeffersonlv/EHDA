<?php

namespace App\Support;

use App\Models\Company;
use App\Models\User;

/**
 * Empresa em manutenção pelo administrador da plataforma (ADR-0016). Só o middleware
 * SetActingCompany define o valor, a partir da empresa da URL (nunca do corpo da requisição),
 * e o limpa ao fim da requisição. Vale apenas para o administrador da plataforma: para usuários
 * de empresa a empresa continua sendo a deles.
 */
final class ActingCompany
{
    private static ?Company $company = null;

    public static function set(?Company $company): void
    {
        self::$company = $company;
    }

    public static function current(): ?Company
    {
        return self::$company;
    }

    /**
     * Empresa efetiva de quem age: a própria (usuário de empresa) ou a da URL (admin da plataforma).
     */
    public static function idFor(?User $user): ?int
    {
        if ($user === null) {
            return null;
        }

        if ($user->company_id !== null) {
            return (int) $user->company_id;
        }

        return $user->isPlatformAdmin() && self::$company !== null ? (int) self::$company->getKey() : null;
    }

    /**
     * A manutenção em curso é da plataforma (auditoria com meta.via = "platform").
     */
    public static function viaPlatform(?User $user): bool
    {
        return $user !== null && $user->isPlatformAdmin() && self::$company !== null;
    }
}

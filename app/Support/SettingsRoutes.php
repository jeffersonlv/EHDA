<?php

namespace App\Support;

use App\Models\Company;

/**
 * As telas de usuários, perfis e ajustes individuais (M6b) servem a duas áreas: Configurações da empresa
 * (Admin da empresa) e /admin/companies/{company} (plataforma, ADR-0016). Este objeto resolve as rotas de
 * cada contexto, para as views serem as mesmas.
 */
final class SettingsRoutes
{
    public function __construct(private readonly ?Company $company = null) {}

    public function platform(): bool
    {
        return $this->company !== null;
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    /**
     * @param  string  $name  ex.: "users.edit"
     */
    public function url(string $name, mixed ...$parameters): string
    {
        return $this->company === null
            ? route("settings.{$name}", $parameters)
            : route("admin.companies.{$name}", [$this->company, ...$parameters]);
    }

    public function timezone(): string
    {
        return ($this->company ?? auth()->user()->company)->timezone();
    }
}

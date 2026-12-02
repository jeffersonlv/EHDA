<?php

namespace App\Policies;

use App\Enums\Module;

/**
 * Simulações da calculadora: 404 entre empresas, 403 sem a ação do módulo (CompanyScopedPolicy).
 * Usar a calculadora não depende de outros módulos; origens e colunas de outros módulos são
 * filtradas por SimulationVisibility, não pela policy.
 */
class PriceSimulationPolicy extends CompanyScopedPolicy
{
    protected function module(): Module
    {
        return Module::Calculator;
    }
}

<?php

namespace App\Services\Plans;

use App\Models\PlanStorageLimit;

/**
 * Catálogo de planos com a cota de armazenamento definida pela plataforma (sobrepõe config/plans.php).
 * Planos sem envio de arquivos ficam em 0 MB, sem exceção.
 */
class PlanCatalog
{
    public const MAX_STORAGE_MB = 102400;

    /** @return array<string, array<string, mixed>> */
    public function plans(): array
    {
        $plans = config('plans.plans');
        $overrides = PlanStorageLimit::query()->pluck('storage_mb', 'plan')->all();

        foreach ($plans as $key => $definition) {
            if (array_key_exists($key, $overrides) && $definition['upload']) {
                $plans[$key]['storage_mb'] = (int) $overrides[$key];
            }
        }

        return $plans;
    }

    /** Cota em MB de um plano, já com a definição da plataforma. */
    public function storageMb(string $plan): int
    {
        return (int) ($this->plans()[$plan]['storage_mb'] ?? 0);
    }
}

<?php

namespace App\Services\Documents;

use App\Models\Company;
use App\Services\Plans\PlanService;

/**
 * Uso da cota de armazenamento da empresa (documentos, anexos e PDFs), lido do servidor (A04a, RA13).
 * Só lê a própria empresa que recebe; nunca aceita empresa de fora. Os níveis são calculados em inteiros.
 */
final class StorageUsage
{
    public const WARNING_PERCENT = 80;

    public const CRITICAL_PERCENT = 95;

    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly PlanService $plans,
    ) {}

    /**
     * @return array{used: int, quota: int, percent: int, level: string, can_upload: bool, plan: string}
     */
    public function summary(Company $company): array
    {
        $features = $this->plans->features($company);
        $used = $this->storage->usedBytes($company);
        $quota = $features->storageBytes();

        return [
            'used' => $used,
            'quota' => $quota,
            'percent' => self::percent($used, $quota),
            'level' => self::levelFor($used, $quota),
            'can_upload' => $features->canUpload(),
            'plan' => $features->label(),
        ];
    }

    /** Percentual inteiro, limitado a 100. Sem cota = 0. */
    public static function percent(int $used, int $quota): int
    {
        if ($quota <= 0) {
            return 0;
        }

        return (int) min(100, intdiv(max(0, $used) * 100, $quota));
    }

    /**
     * none (sem cota), ok, warning (a partir de 80%), critical (a partir de 95%), full (100% ou mais).
     */
    public static function levelFor(int $used, int $quota): string
    {
        if ($quota <= 0) {
            return 'none';
        }

        if ($used >= $quota) {
            return 'full';
        }

        if ($used * 100 >= $quota * self::CRITICAL_PERCENT) {
            return 'critical';
        }

        if ($used * 100 >= $quota * self::WARNING_PERCENT) {
            return 'warning';
        }

        return 'ok';
    }
}

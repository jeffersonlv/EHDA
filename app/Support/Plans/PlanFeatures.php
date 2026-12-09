<?php

namespace App\Support\Plans;

use InvalidArgumentException;

/**
 * Capacidades de um plano (A04a). Função pura: recebe o catálogo, não lê configuração.
 */
final class PlanFeatures
{
    /** @param  array<string, mixed>  $definition */
    private function __construct(
        private readonly string $plan,
        private readonly array $definition,
    ) {}

    /**
     * @param  array<string, array<string, mixed>>  $catalog  o bloco "plans" de config/plans.php
     */
    public static function forPlan(string $plan, array $catalog): self
    {
        $definition = $catalog[$plan] ?? null;

        if (! is_array($definition)) {
            throw new InvalidArgumentException("Plano desconhecido: {$plan}");
        }

        return new self($plan, $definition);
    }

    public function plan(): string
    {
        return $this->plan;
    }

    public function label(): string
    {
        return (string) $this->definition['label'];
    }

    public function maxUsers(): int
    {
        return (int) $this->definition['max_users'];
    }

    public function canUpload(): bool
    {
        return (bool) $this->definition['upload'];
    }

    public function storageBytes(): int
    {
        return (int) $this->definition['storage_mb'] * 1024 * 1024;
    }

    /** none | weekly | daily */
    public function digest(): string
    {
        return (string) $this->definition['digest'];
    }

    public function mcp(): bool
    {
        return (bool) $this->definition['mcp'];
    }
}

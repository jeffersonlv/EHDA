<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\User;

/** Nova simulação de preço (sem orçamento nem item de edital de origem). Prévia primeiro. */
class CreatePriceSimulationTool extends PriceSimulationWriteTool
{
    public function name(): string
    {
        return 'create_price_simulation';
    }

    public function description(): string
    {
        return 'Prévia de uma simulação de preço nova. Não grava: o preço final é calculado aqui e mostrado na prévia. '
            .'Números com ponto decimal. Se o usuário confirmar, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => $this->inputProperties(),
            'required' => ['cost', 'freight', 'tax_pct', 'margin_pct', 'quantity'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['calculator.create'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        return $this->normalize($args);
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $simulation = $this->service()->save(new PriceSimulation, $this->dataFor($prepared), $user);

        return ['data' => ['uuid' => $simulation->uuid, 'final_price' => $prepared['final_price']], 'rows' => 1];
    }
}

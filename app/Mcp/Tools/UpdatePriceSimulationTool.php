<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\User;

/** Correção de uma simulação salva: envia o uuid e os valores novos (todos). Origens não mudam. Prévia primeiro. */
class UpdatePriceSimulationTool extends PriceSimulationWriteTool
{
    public function name(): string
    {
        return 'update_price_simulation';
    }

    public function description(): string
    {
        return 'Prévia da correção de uma simulação salva (uuid de list_price_simulations). Envie todos os valores, como na tela. '
            .'Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => array_merge(['simulation' => ['type' => 'string', 'description' => 'uuid da simulação.']], $this->inputProperties()),
            'required' => ['simulation', 'cost', 'freight', 'tax_pct', 'margin_pct', 'quantity'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['calculator.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $simulation = $this->simulation((string) ($args['simulation'] ?? ''));

        return ['simulation' => $simulation->uuid] + $this->normalize($args);
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $simulation = $this->simulation($prepared['simulation']);
        $this->service()->save($simulation, $this->dataFor($prepared), $user);

        return ['data' => ['uuid' => $simulation->uuid, 'final_price' => $prepared['final_price']], 'rows' => 1];
    }
}

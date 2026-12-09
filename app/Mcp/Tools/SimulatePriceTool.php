<?php

namespace App\Mcp\Tools;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\Company;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;
use App\Support\Money;
use App\Support\Pricing\InvalidPriceInput;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceInput;
use Illuminate\Validation\ValidationException;

/**
 * Calculadora de preço (A04c §2): função pura, nada é gravado. A margem líquida só sai com "Margens e
 * valores financeiros" (Ver), como na tela da calculadora.
 */
class SimulatePriceTool extends BaseTool
{
    public function name(): string
    {
        return 'simulate_price';
    }

    public function description(): string
    {
        return 'Simula o preço final de venda com a calculadora da empresa. Não grava nada. Valores com ponto decimal, ex.: "80.00". O frete é o total do lote, não por unidade.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'cost' => ['type' => 'string', 'description' => 'Custo unitário, ex.: "80.00".'],
                'freight' => ['type' => 'string', 'description' => 'Frete total do lote, ex.: "150.00".'],
                'tax_pct' => ['type' => 'string', 'description' => 'Tributo em percentual, ex.: "6".'],
                'margin_pct' => ['type' => 'string', 'description' => 'Margem desejada em percentual, ex.: "12".'],
                'quantity' => ['type' => 'string', 'description' => 'Quantidade, ex.: "200".'],
                'reference_price' => ['type' => 'string', 'description' => 'Preço de referência do edital, opcional.'],
            ],
            'required' => ['cost', 'freight', 'tax_pct', 'margin_pct', 'quantity'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['calculator.view'];
    }

    public function run(array $args, User $user, Company $company): array
    {
        foreach (['cost', 'freight', 'tax_pct', 'margin_pct', 'quantity'] as $field) {
            if (! is_string($args[$field] ?? null)) {
                throw ValidationException::withMessages([$field => "Informe {$field} como texto."]);
            }
        }

        try {
            $input = PriceInput::fromStrings(
                $args['cost'],
                $args['freight'],
                $args['tax_pct'],
                $args['margin_pct'],
                isset($args['reference_price']) && is_string($args['reference_price']) ? $args['reference_price'] : null,
                $args['quantity'],
            );
        } catch (InvalidPriceInput $e) {
            throw ValidationException::withMessages(['price' => 'Valor inválido: '.$e->getMessage()]);
        }

        $result = PriceCalculator::calculate($input);

        $data = [
            'final_unit_price' => Money::fromCents($result->finalCents),
            'final_total' => $result->finalTotalCents === null ? null : Money::fromCents((int) $result->finalTotalCents),
            'verdict' => $result->verdict?->value,
        ];

        if (app(PermissionResolver::class)->allows($user, Module::Financials, PermissionAction::View)) {
            $data['net_margin_pct'] = $result->netMarginBp === null ? null : Money::formatPercent($result->netMarginBp);
        }

        return ['data' => $data, 'rows' => 1];
    }
}

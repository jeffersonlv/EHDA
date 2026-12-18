<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\User;
use App\Services\Pricing\PriceSimulationService;
use App\Support\Money;
use App\Support\Pricing\InvalidPriceInput;
use App\Support\Pricing\PriceCalculator;
use App\Support\Pricing\PriceInput;
use App\Support\Pricing\PriceOutOfRange;
use Illuminate\Validation\ValidationException;

/**
 * Base de criar e corrigir simulação de preço via MCP. Mesmas contas da calculadora (PriceCalculator); o servidor
 * recalcula o preço final e a margem. Simulação criada por aqui não tem origem (orçamento ou item de edital):
 * as origens só vêm pela tela.
 */
abstract class PriceSimulationWriteTool extends BaseTool implements McpWriteTool
{
    /** @return array<string, mixed> */
    protected function inputProperties(): array
    {
        return [
            'title' => ['type' => 'string', 'maxLength' => 120],
            'cost' => ['type' => 'string', 'description' => 'Custo unitário, ex.: "80.00".'],
            'freight' => ['type' => 'string', 'description' => 'Frete total, ex.: "150.00".'],
            'tax_pct' => ['type' => 'string', 'description' => 'Impostos em %, ex.: "6.5".'],
            'margin_pct' => ['type' => 'string', 'description' => 'Margem desejada em %, ex.: "12".'],
            'reference_price' => ['type' => 'string', 'description' => 'Preço de referência, opcional.'],
            'quantity' => ['type' => 'string', 'description' => 'Quantidade, ex.: "200".'],
        ];
    }

    /**
     * Valida os números e devolve a entrada normalizada com o preço final calculado pelo servidor.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    protected function normalize(array $args): array
    {
        $fields = ['cost', 'freight', 'tax_pct', 'margin_pct', 'quantity'];
        $values = [];

        foreach ($fields as $field) {
            $values[$field] = is_string($args[$field] ?? null) ? trim($args[$field]) : '';
        }

        $reference = is_string($args['reference_price'] ?? null) && trim($args['reference_price']) !== '' ? trim($args['reference_price']) : null;
        $title = is_string($args['title'] ?? null) && trim($args['title']) !== '' ? trim($args['title']) : null;

        if (in_array('', $values, true)) {
            throw ValidationException::withMessages(['cost' => 'Informe custo, frete, impostos, margem e quantidade.']);
        }

        try {
            $input = PriceInput::fromStrings($values['cost'], $values['freight'], $values['tax_pct'], $values['margin_pct'], $reference, $values['quantity']);
        } catch (PriceOutOfRange) {
            throw ValidationException::withMessages(['margin_pct' => 'Valor fora do limite da calculadora.']);
        } catch (InvalidPriceInput $e) {
            throw ValidationException::withMessages([$e->field => 'Número inválido.']);
        }

        $taxBp = Money::percentToBasisPoints($values['tax_pct']);
        $marginBp = Money::percentToBasisPoints($values['margin_pct']);

        if ($taxBp === null || $marginBp === null || $taxBp + $marginBp >= PriceCalculator::BASIS) {
            throw ValidationException::withMessages(['margin_pct' => 'Impostos e margem juntos precisam ser menores que 100%.']);
        }

        $result = PriceCalculator::calculate($input);

        return [
            'title' => $title,
            'cost' => $values['cost'],
            'freight' => $values['freight'],
            'tax_pct' => $values['tax_pct'],
            'margin_pct' => $values['margin_pct'],
            'reference_price' => $reference,
            'quantity' => $values['quantity'],
            'final_price' => Money::fromCents($result->finalCents),
        ];
    }

    /** @param  array<string, mixed>  $prepared */
    protected function dataFor(array $prepared): array
    {
        return array_diff_key($prepared, ['final_price' => true]);
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Simulação da empresa do token; outra retorna "não encontrada". */
    protected function simulation(string $uuid): PriceSimulation
    {
        return PriceSimulation::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['simulation' => 'Simulação não encontrada.']);
    }

    protected function service(): PriceSimulationService
    {
        return app(PriceSimulationService::class);
    }
}

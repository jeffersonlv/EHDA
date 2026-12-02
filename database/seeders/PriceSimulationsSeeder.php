<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\Quote;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Pricing\PriceSimulationService;
use App\Support\Money;

/**
 * Simulações de demonstração do M4 (chamado pelo DatabaseSeeder depois dos orçamentos). Os resultados saem
 * do PriceSimulationService (PriceCalculator), nunca digitados. Empresa A: as 4 do protótipo e o
 * preço de referência nos itens 1 e 2 do PE 045; empresa B: 1. Sem auditoria (não é ação de usuário).
 * Idempotente: não recria simulação com as mesmas origens e entradas.
 */
class PriceSimulationsSeeder
{
    public function __construct(private readonly PriceSimulationService $service) {}

    public function run(Company $a, Company $b, User $userA, User $userB): void
    {
        AuditLogger::withoutModelEvents(function () use ($a, $b, $userA, $userB) {
            $this->companyA($a, $userA);
            $this->companyB($b, $userB);
        });
    }

    private function companyA(Company $company, User $user): void
    {
        $tender = fn (string $number) => Tender::query()->forCompany($company)->where('number', $number)->firstOrFail();
        $item = fn (string $number, int $n) => TenderItem::query()->forCompany($company)->where('tender_id', $tender($number)->getKey())->where('number', $n)->firstOrFail();
        $quote = fn (int $number) => Quote::query()->forCompany($company)->where('number', $number)->firstOrFail();

        $item1 = $item('PE 045/2026', 1);
        $item2 = $item('PE 045/2026', 2);
        $this->reference($item1, '17.90');
        $this->reference($item2, '17.20');

        // Detergente a partir do ORC-0234 (frete R$ 320,00 ÷ 400 = 0,80): 15,69 · 24,47% · Compensa.
        $this->simulate($company, $user, ['cost' => '11.20', 'freight' => '0.80', 'tax_pct' => '8.5', 'margin_pct' => '15', 'reference_price' => '17.90', 'quantity' => '400'], $quote(234), $item1);
        // Desinfetante a partir do orçamento da Brilho Sul (ORC-0231, frete R$ 150,00 ÷ 300 = 0,50): Não compensa.
        $this->simulate($company, $user, ['cost' => '8.90', 'freight' => '0.50', 'tax_pct' => '12', 'margin_pct' => '40', 'reference_price' => '17.20', 'quantity' => '300'], $quote(231), $item2);
        // Avulsa, sem referência: sem veredito.
        $this->simulate($company, $user, ['title' => 'Monitor 24"', 'cost' => '620.00', 'freight' => '25.00', 'tax_pct' => '10', 'margin_pct' => '18', 'reference_price' => null, 'quantity' => '5'], null, null);
        // Luva nitrílica do PE 088: Compensa.
        $this->simulate($company, $user, ['cost' => '31.50', 'freight' => '1.20', 'tax_pct' => '9', 'margin_pct' => '15', 'reference_price' => '48.00', 'quantity' => '120'], null, $this->reference($item('PE 088/2026', 1), '48.00'));
    }

    private function companyB(Company $company, User $user): void
    {
        $tender = Tender::query()->forCompany($company)->where('number', 'PE 201/2026')->firstOrFail();
        $item = TenderItem::query()->forCompany($company)->where('tender_id', $tender->getKey())->where('number', 1)->firstOrFail();
        $quote = Quote::query()->forCompany($company)->where('number', 1)->firstOrFail();

        $this->reference($item, '520.00');
        // Frete R$ 450,00 ÷ 240 = 1,875 → 1,88.
        $this->simulate($company, $user, ['cost' => '389.90', 'freight' => '1.88', 'tax_pct' => '12', 'margin_pct' => '15', 'reference_price' => '520.00', 'quantity' => '240'], $quote, $item);
    }

    private function reference(TenderItem $item, string $price): TenderItem
    {
        if ((string) $item->reference_price !== $price) {
            $item->reference_price = $price;
            $item->save();
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function simulate(Company $company, User $user, array $data, ?Quote $quote, ?TenderItem $item): void
    {
        $exists = PriceSimulation::query()->forCompany($company)
            ->where('quote_id', $quote?->getKey())->where('tender_item_id', $item?->getKey())
            ->where('cost', Money::fromCents(Money::scaled($data['cost'], 2)))
            ->where('margin_pct', Money::fromCents(Money::percentToBasisPoints((string) $data['margin_pct'])))
            ->exists();

        if ($exists) {
            return;
        }

        $simulation = new PriceSimulation;
        $simulation->forceFill(['company_id' => $company->getKey()]);
        $this->service->save($simulation, $data, $user, $quote, $item);
    }
}

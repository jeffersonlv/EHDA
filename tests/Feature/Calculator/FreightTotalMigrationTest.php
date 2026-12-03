<?php

use App\Models\Company;
use App\Models\PriceSimulation;
use Illuminate\Support\Facades\DB;

/**
 * A01 (item 6): a migration converte o frete salvo de "por unidade" para TOTAL (× quantidade, meio-para-cima),
 * usa calculation_version como marcador (1 → 2), é idempotente e reverte.
 */
function freightMigration()
{
    return require database_path('migrations/2026_12_07_000002_convert_price_simulation_freight_to_total.php');
}

/**
 * Simulação no formato antigo (versão 1, frete por unidade).
 */
function oldSimulation(Company $company, string $freight, string $quantity): PriceSimulation
{
    return PriceSimulation::factory()->standalone()->create([
        'company_id' => $company->id, 'freight' => $freight, 'quantity' => $quantity, 'calculation_version' => 1,
        'final_price' => '1.00', 'net_margin' => null, 'worth_it' => null,
    ]);
}

function stored(PriceSimulation $s): array
{
    $row = DB::table('price_simulations')->where('id', $s->id)->first();

    return [number_format((float) $row->freight, 2, '.', ''), (int) $row->calculation_version];
}

it('converts only version 1 rows to a total, marks them 2, and does nothing the second time', function () {
    $company = Company::factory()->create();
    $a = oldSimulation($company, '0.80', '400.000');
    $b = oldSimulation($company, '0.33', '2.500');
    $c = oldSimulation($company, '0.00', '10.000');
    $new = PriceSimulation::factory()->standalone()->create(['company_id' => $company->id, 'freight' => '320.00', 'quantity' => '400.000']);

    expect($new->calculation_version)->toBe(2);

    freightMigration()->up();

    // 0,33 × 2,5 = 0,825 → 0,83 (meio-para-cima); a linha nova (versão 2) não é tocada.
    expect(stored($a))->toBe(['320.00', 2])->and(stored($b))->toBe(['0.83', 2])->and(stored($c))->toBe(['0.00', 2])->and(stored($new))->toBe(['320.00', 2]);

    freightMigration()->up();

    expect(stored($a))->toBe(['320.00', 2])->and(stored($b))->toBe(['0.83', 2])->and(stored($new))->toBe(['320.00', 2]);
});

it('reverts version 2 rows (new ones included) to a per-unit freight and version 1', function () {
    $company = Company::factory()->create();
    $a = oldSimulation($company, '0.80', '400.000');
    $new = PriceSimulation::factory()->standalone()->create(['company_id' => $company->id, 'freight' => '150.00', 'quantity' => '300.000']);

    freightMigration()->up();
    freightMigration()->down();

    expect(stored($a))->toBe(['0.80', 1])->and(stored($new))->toBe(['0.50', 1]);

    freightMigration()->down();

    expect(stored($a))->toBe(['0.80', 1])->and(stored($new))->toBe(['0.50', 1]);
});

it('keeps a fractional quantity within one cent of the old per-unit freight', function () {
    $s = oldSimulation(Company::factory()->create(), '0.33', '2.500');

    freightMigration()->up();
    [$total] = stored($s);
    freightMigration()->down();
    [$unit] = stored($s);

    expect(abs((float) $total - 0.33 * 2.5))->toBeLessThanOrEqual(0.005 + 1e-9)->and(abs((float) $unit - 0.33))->toBeLessThanOrEqual(0.01);
});

it('aborts without changing anything and lists the simulations when a total would not fit the column (REV10-02)', function () {
    $company = Company::factory()->create();
    $ok = oldSimulation($company, '0.80', '400.000');
    $big = oldSimulation($company, '99999999.99', '2000000.000');

    expect(fn () => freightMigration()->up())->toThrow(RuntimeException::class, $big->uuid);

    expect(stored($ok))->toBe(['0.80', 1])->and(stored($big))->toBe(['99999999.99', 1]);
});

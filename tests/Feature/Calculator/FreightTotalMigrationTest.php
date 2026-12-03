<?php

use App\Models\Company;
use App\Models\PriceSimulation;
use Illuminate\Support\Facades\DB;

/**
 * A01 (item 6): a migration converte o frete salvo de "por unidade" para TOTAL (× quantidade, meio-para-cima) e reverte.
 */
it('converts the stored freight to a total on up() and back on down()', function () {
    $company = Company::factory()->create();
    $migration = require database_path('migrations/2026_12_07_000002_convert_price_simulation_freight_to_total.php');

    $a = PriceSimulation::factory()->standalone()->create(['company_id' => $company->id, 'freight' => '0.80', 'quantity' => '400.000']);
    $b = PriceSimulation::factory()->standalone()->create(['company_id' => $company->id, 'freight' => '0.33', 'quantity' => '2.500']);
    $c = PriceSimulation::factory()->standalone()->create(['company_id' => $company->id, 'freight' => '0.00', 'quantity' => '10.000']);

    $migration->up();

    $freight = fn ($s) => number_format((float) DB::table('price_simulations')->where('id', $s->id)->value('freight'), 2, '.', '');
    expect($freight($a))->toBe('320.00')->and($freight($b))->toBe('0.83')->and($freight($c))->toBe('0.00');

    $migration->down();

    expect($freight($a))->toBe('0.80')->and($freight($b))->toBe('0.33')->and($freight($c))->toBe('0.00');
});

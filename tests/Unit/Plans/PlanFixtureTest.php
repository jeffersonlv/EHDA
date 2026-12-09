<?php

use App\Support\Plans\PlanFeatures;
use App\Support\Plans\PlanResolver;
use Carbon\CarbonImmutable;

// Fixture do diretor de TI (tests/Fixtures/plan-cases.json): fonte da verdade, calculada de forma independente.
$fixture = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/plan-cases.json'), true);

dataset('plan_resolution', collect($fixture['plan_resolution'])->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all());
dataset('plan_limits', collect($fixture['plan_limits'])->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all());

it('resolve o plano efetivo conforme a fixture', function (array $case) {
    $result = PlanResolver::resolve(
        $case['input']['subscriptions'],
        CarbonImmutable::parse($case['input']['now']),
        $case['input']['company_timezone'],
    );

    expect($result)->toEqual($case['expected']);
})->with('plan_resolution');

it('aplica os limites de cada plano conforme a fixture', function (array $case) {
    $plan = $case['input']['plan'] === 'legacy' ? PlanResolver::LEGACY_PLAN : $case['input']['plan'];
    $catalog = require dirname(__DIR__, 3).'/config/plans.php';
    $features = PlanFeatures::forPlan($plan, $catalog['plans']);

    expect([
        'users' => $features->maxUsers(),
        'upload' => $features->canUpload(),
        'quota_bytes' => $features->storageBytes(),
        'email_cadence' => $features->digest(),
        'mcp' => $features->mcp(),
    ])->toEqual($case['expected']);
})->with('plan_limits');

<?php

use App\Support\PostSale\AwardedTotal;
use App\Support\PostSale\CommitmentArithmetic;
use App\Support\PostSale\PostSaleException;

// Fixture do diretor de TI (tests/Fixtures/post-sale-cases.json): fonte da verdade, calculada de forma independente.
dataset('awarded total cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/post-sale-cases.json'), true)['awarded_total'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

dataset('commitment quantity cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/post-sale-cases.json'), true)['commitment_quantity'];

    return collect($cases)->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
});

it('calcula o total adjudicado conforme o caso', function (array $case) {
    $run = fn () => AwardedTotal::cents($case['input']['unit_price'], $case['input']['quantity']);

    if (isset($case['expected']['error'])) {
        try {
            $run();
            $this->fail('Esperava o erro '.$case['expected']['error']);
        } catch (PostSaleException $e) {
            expect($e->reason)->toBe($case['expected']['error']);
        }

        return;
    }

    expect($run())->toBe($case['expected']['total_cents']);
})->with('awarded total cases');

it('confere a quantidade empenhada conforme o caso', function (array $case) {
    $input = $case['input'];
    $run = fn () => CommitmentArithmetic::remaining($input['awarded_quantity'], $input['other_commitments'], $input['quantity']);

    if (isset($case['expected']['error'])) {
        try {
            $run();
            $this->fail('Esperava o erro '.$case['expected']['error']);
        } catch (PostSaleException $e) {
            expect($e->reason)->toBe($case['expected']['error']);
        }

        return;
    }

    expect($run())->toBe($case['expected']['remaining_milli']);
})->with('commitment quantity cases');

it('soma o valor do empenho com os itens já arredondados e respeita o limite', function () {
    expect(CommitmentArithmetic::noteAmount([2_760_000, 2_100_000]))->toBe(4_860_000);

    expect(fn () => CommitmentArithmetic::noteAmount([AwardedTotal::MAX_CENTS, 1]))->toThrow(PostSaleException::class);
});

it('keeps the pure classes free of database, auth and facades', function () {
    foreach ([AwardedTotal::class, CommitmentArithmetic::class] as $class) {
        $source = file_get_contents((new ReflectionClass($class))->getFileName());

        expect($source)->not->toContain('Illuminate\\')->and($source)->not->toContain('auth(');
    }
});

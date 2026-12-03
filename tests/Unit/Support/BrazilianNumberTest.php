<?php

use App\Support\BrazilianNumber;

// Fixture do diretor de TI (gerada de forma independente), a mesma que o Vitest consome (paridade PHP × JS).
dataset('brazilian number cases', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/br-number-cases.json'), true)['cases'];

    return collect($cases)->mapWithKeys(fn (array $case) => [json_encode($case['input']) => [$case['input'], $case['expected']]])->all();
});

it('parses the brazilian number fixture', function (string $input, ?string $expected) {
    expect(BrazilianNumber::tryParse($input))->toBe($expected);
})->with('brazilian number cases');

it('returns invalid input unchanged (without spaces) for the validation to reject', function (string $input, ?string $expected) {
    expect(BrazilianNumber::parse($input))->toBe($expected ?? (string) preg_replace('/\s+/u', '', $input));
})->with('brazilian number cases');

it('reads a thousands dot without a comma as thousands, and keeps canonical decimals as they come', function () {
    expect(BrazilianNumber::parse('1.234'))->toBe('1234')->and(BrazilianNumber::parse('1,5'))->toBe('1.5')
        ->and(BrazilianNumber::parse('0.5'))->toBe('0.5')->and(BrazilianNumber::parse('1.234,567'))->toBe('1234.567');
});

it('returns invalid UTF-8 input unchanged instead of an empty string (REV7-03)', function () {
    expect(BrazilianNumber::parse("\xFF1"))->toBe("\xFF1")->and(BrazilianNumber::tryParse("\xFF1"))->toBeNull();
});

// REV10-11: paridade do prefixo "R$" (parseMoney × stripCurrency do JS) pela mesma fixture do Vitest.
it('parses money typed with the R$ prefix like the JS side', function () {
    $cases = json_decode(file_get_contents(dirname(__DIR__, 2).'/Fixtures/money-input-cases.json'), true)['cases'];

    foreach ($cases as $case) {
        $parsed = BrazilianNumber::parseMoney($case['input']);

        expect(BrazilianNumber::tryParse($parsed))->toBe($case['expected'], $case['input']);
    }
});

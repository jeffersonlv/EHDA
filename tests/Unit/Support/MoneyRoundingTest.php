<?php

use App\Support\BrazilianNumber;
use App\Support\Money;

/*
| M4 — aritmética inteira da calculadora (plano 2.1): sem float, meio-para-cima simétrico, teto só no valor final.
*/

it('roundDiv rounds half away from zero, symmetric for negatives', function (int $n, int $d, int $expected) {
    expect(Money::roundDiv($n, $d))->toBe($expected);
})->with([
    [5, 2, 3], [-5, 2, -3], [4, 2, 2], [-3125, 10, -313], [3125, 10, 313], [1, 3, 0], [2, 3, 1], [0, 7, 0], [7, -2, -4], [-7, -2, 4],
]);

it('roundDiv rejects a zero divisor and integer overflow', function () {
    expect(fn () => Money::roundDiv(1, 0))->toThrow(DivisionByZeroError::class)
        ->and(fn () => Money::roundDiv(PHP_INT_MAX, 3))->toThrow(OverflowException::class);
});

it('ceilDiv only rounds up when there is a remainder', function () {
    expect(Money::ceilDiv(10000, 5000))->toBe(2)->and(Money::ceilDiv(10001, 5000))->toBe(3)->and(Money::ceilDiv(0, 5))->toBe(0);
    expect(fn () => Money::ceilDiv(1, 0))->toThrow(InvalidArgumentException::class);
});

it('multiplyMilli rounds half up and returns null on overflow', function () {
    expect(Money::multiplyMilli(1569, 12500))->toBe(19613)
        ->and(Money::multiplyMilli(1569, 1))->toBe(2)
        ->and(Money::multiplyMilli(-1569, 12500))->toBe(-19613)
        ->and(Money::multiplyMilli(99999999999999, 9999999999999))->toBeNull()
        ->and(Money::multiplyMilli(0, 9999999999999))->toBe(0);
});

it('parses percentages and quantities without rounding the input', function () {
    expect(Money::percentToBasisPoints('8.5'))->toBe(850)->and(Money::percentToBasisPoints('8.50'))->toBe(850)->and(Money::percentToBasisPoints('99.99'))->toBe(9999)
        ->and(Money::percentToBasisPoints('8.555'))->toBeNull()->and(Money::percentToBasisPoints('-1'))->toBeNull()->and(Money::percentToBasisPoints('abc'))->toBeNull()
        ->and(Money::quantityToMilli('400'))->toBe(400000)->and(Money::quantityToMilli('1234.5'))->toBe(1234500)->and(Money::quantityToMilli('1.500'))->toBe(1500)->and(Money::quantityToMilli('1,5'))->toBeNull()->and(Money::quantityToMilli('1.0005'))->toBeNull();
});

it('scales canonical decimals only (no pt-BR heuristic outside the edge, R1)', function (string $text, ?int $cents) {
    expect(Money::scaled($text, 2))->toBe($cents);
})->with([['1234.56', 123456], ['11.2', 1120], ['11.20', 1120], ['1.234', null], ['11.205', null], ['11,20', null], ['', null], ['1e3', null]]);

it('formats percentages, quantities and decimals for inputs', function () {
    expect(Money::formatPercent(2447))->toBe('24,47%')->and(Money::formatPercent(-313))->toBe('-3,13%')->and(Money::formatPercent(8937))->toBe('89,37%')->and(Money::formatPercent(5))->toBe('0,05%')
        ->and(Money::formatMilli(400000))->toBe('400')->and(Money::formatMilli(12500))->toBe('12,5')->and(Money::formatMilli(2000000))->toBe('2.000')
        ->and(Money::inputTrim('8.50'))->toBe('8,5')->and(Money::inputTrim('400.000'))->toBe('400')->and(Money::inputTrim('15.00'))->toBe('15')->and(Money::inputTrim('100'))->toBe('100')
        ->and(Money::fromMilli(12500))->toBe('12.500');
});

it('keeps float and rounding helpers out of the calculator classes (integers only)', function () {
    foreach ([app_path('Support/Pricing/PriceCalculator.php'), app_path('Support/Pricing/PriceInput.php'), app_path('Support/Money.php')] as $file) {
        $code = file_get_contents($file);
        // Sem comentários: o que importa é o código.
        $code = preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $code);

        expect($code)->not->toMatch('/\((float|double)\)|floatval\(|\bround\(|\bfloor\(|\bceil\(|bcdiv|bcmul|gmp_/');
    }
});

it('formats stored decimals for forms in pt-BR and leaves invalid text alone (R1b)', function () {
    expect(Money::input('1234.56'))->toBe('1.234,56')->and(Money::input('11.20'))->toBe('11,20')->and(Money::input('0.80'))->toBe('0,80')->and(Money::input(null))->toBe('')
        ->and(Money::input('1.234.5'))->toBe('1.234.5')->and(Money::input(['x']))->toBe('')
        ->and(Money::inputTrim('1.500'))->toBe('1,5')->and(Money::inputTrim('1500.000'))->toBe('1.500')->and(Money::inputTrim('1234.567'))->toBe('1.234,567')
        ->and(Money::inputTrim('0.001'))->toBe('0,001')->and(Money::inputTrim('1234567.000'))->toBe('1.234.567');
});

it('round-trips every formatted value through the parser unchanged', function (string $stored) {
    expect(BrazilianNumber::parse(Money::inputTrim($stored)))->toBe(rtrim(rtrim($stored, '0'), '.') ?: '0');
})->with(['1.500', '1500.000', '1234.567', '0.001', '999.999', '1000.000', '12.500', '9999999999.999', '400.000', '10.000']);

<?php

use App\Rules\Cnpj;
use App\Support\Cnpj as CnpjValue;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class);

function cnpjPasses(string $value): bool
{
    return Validator::make(['cnpj' => $value], ['cnpj' => [new Cnpj]])->passes();
}

it('accepts valid numeric CNPJs with and without mask', function (string $cnpj) {
    expect(cnpjPasses($cnpj))->toBeTrue();
})->with(['11.222.333/0001-81', '11222333000181', '45.723.174/0001-10', ' 45723174000110 ']);

it('accepts valid alphanumeric CNPJs', function (string $cnpj) {
    expect(cnpjPasses($cnpj))->toBeTrue()
        ->and(CnpjValue::normalize($cnpj))->toBe('12ABC34501DE35');
})->with(['12.ABC.345/01DE-35', '12ABC34501DE35', '12.abc.345/01de-35']);

it('rejects wrong check digits, wrong length and repeated sequences', function (string $cnpj) {
    expect(cnpjPasses($cnpj))->toBeFalse();
})->with([
    'dígito errado' => '11.222.333/0001-82',
    'alfanumérico com dígito errado' => '12.ABC.345/01DE-36',
    'curto' => '1122233300018',
    'longo' => '112223330001811',
    'repetido' => '00.000.000/0000-00',
    'repetido 1' => '11111111111111',
    'letra no dígito' => '12ABC34501DE3A',
    'caractere inválido' => '12ABC345*1DE35',
]);

it('treats empty values as invalid', function () {
    expect(CnpjValue::isValid(''))->toBeFalse()
        ->and(CnpjValue::isValid(null))->toBeFalse()
        ->and(Validator::make(['cnpj' => ''], ['cnpj' => ['required', new Cnpj]])->fails())->toBeTrue();
});

it('formats CNPJs with the standard mask', function () {
    expect(CnpjValue::format('11222333000181'))->toBe('11.222.333/0001-81')
        ->and(CnpjValue::format('12abc34501de35'))->toBe('12.ABC.345/01DE-35');
});

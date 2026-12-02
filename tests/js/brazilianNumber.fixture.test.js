// Paridade PHP × JS do parser de entrada brasileira (REV3-03 / REV4-07): mesma fixture do diretor de TI que o Pest consome.
import { expect, it } from 'vitest';
import fixture from '../Fixtures/br-number-cases.json' with { type: 'json' };
import { normalize, parseNumber } from '../../resources/js/pricing.js';

it.each(fixture.cases.map((c) => [c.input, c.expected]))('parseNumber(%j) = %j', (input, expected) => {
    expect(parseNumber(input)).toBe(expected);
});

it('normalize devolve o texto sem espaços quando a entrada é inválida', () => {
    expect(normalize(' 1.234.5 ')).toBe('1.234.5');
    expect(normalize('1.234,5')).toBe('1234.5');
});

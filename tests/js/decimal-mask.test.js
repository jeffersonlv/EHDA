// Máscara de moeda e porcentagem enquanto digita (components.js → formatDecimalTyping).
import { describe, expect, it } from 'vitest';
import { formatDecimalTyping } from '../../resources/js/components.js';

describe('formatDecimalTyping', () => {
    it.each([
        ['1234', 2, '1.234'],
        ['1234,5', 2, '1.234,5'],
        ['1.234,56', 2, '1.234,56'],
        ['12.5', 2, '12,5'],
        ['1.234', 2, '1.234'],
        ['1.', 2, '1,'],
        ['12,345', 2, '12,34'],
        ['1,2345', 3, '1,234'],
        [',5', 2, '0,5'],
        ['-1000', 2, '-1.000'],
        ['', 2, ''],
        ['abc12', 2, '12'],
        ['0012', 2, '12'],
        ['1.234.567,89', 2, '1.234.567,89'],
    ])('formats %j with %i decimals as %j', (input, decimals, expected) => {
        expect(formatDecimalTyping(input, decimals)).toBe(expected);
    });

    it('is idempotent, so re-applying on a formatted value changes nothing', () => {
        const once = formatDecimalTyping('1234567,8', 2);
        expect(formatDecimalTyping(once, 2)).toBe(once);
    });
});

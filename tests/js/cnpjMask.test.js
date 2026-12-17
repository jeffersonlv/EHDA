import { describe, expect, it } from 'vitest';
import { formatCnpjMask } from '../../resources/js/components.js';

describe('formatCnpjMask', () => {
    it('formats a numeric CNPJ as typed', () => {
        expect(formatCnpjMask('1')).toBe('1');
        expect(formatCnpjMask('11222')).toBe('11.222');
        expect(formatCnpjMask('112223330001')).toBe('11.222.333/0001');
        expect(formatCnpjMask('11222333000181')).toBe('11.222.333/0001-81');
    });

    it('strips masks typed by hand and uppercases letters (alphanumeric CNPJ)', () => {
        expect(formatCnpjMask('11.222.333/0001-81')).toBe('11.222.333/0001-81');
        expect(formatCnpjMask('ab.cde.fgh/0001-81')).toBe('AB.CDE.FGH/0001-81');
    });

    it('ignores characters past 14', () => {
        expect(formatCnpjMask('112223330001819999')).toBe('11.222.333/0001-81');
    });
});

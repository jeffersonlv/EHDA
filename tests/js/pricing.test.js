// M4 — formatação, parse e exemplo numérico de pricing.js, e contrato do componente Alpine priceCalculator.
import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { calculate, calculateTyped, displayComposition, explain, formatMilli, formatMoney, formatPercent, parseMoney, parsePercent, parseQuantity, roundDiv } from '../../resources/js/pricing.js';
import { priceCalculator } from '../../resources/js/components.js';

// A01: o frete é TOTAL (R$ 0,80 por unidade × 400 = R$ 320,00).
const prototype = { cost: '11,20', freight: '320,00', taxPct: '8,5', marginPct: '15', referencePrice: '17,90', quantity: '400' };

describe('pricing.js helpers', () => {
    it('roundDiv is symmetric half away from zero (Math.round would give -2)', () => {
        expect(roundDiv(5n, 2n)).toBe(3n);
        expect(roundDiv(-5n, 2n)).toBe(-3n);
        expect(roundDiv(-3125n, 10n)).toBe(-313n);
    });

    it('parses like the server: pt-BR with comma, dot as decimal without comma, never rounding input', () => {
        expect(parseMoney('1.234,56')).toBe(123456n);
        expect(parseMoney('11,2')).toBe(1120n);
        expect(parseMoney('11.2')).toBe(1120n);
        expect(parseMoney(' 11,20 ')).toBe(1120n);
        expect(parseMoney('11,205')).toBeNull();
        expect(parsePercent('8,5')).toBe(850n);
        expect(parseQuantity('1,0005')).toBeNull();
        expect(parseQuantity('12,5')).toBe(12500n);
    });

    it('reads canonical decimals only in calculate(); calculateTyped() applies the pt-BR rules first', () => {
        // "7.125" canônico são 7,125 (o servidor recebe o texto já normalizado); digitado, são sete mil cento e vinte e cinco.
        const input = { cost: '2.37', freight: '15.00', taxPct: '9.25', marginPct: '12', referencePrice: '4.10', quantity: '7.125' };
        expect(calculate(input).quantityMilli).toBe(7125n);
        expect(calculateTyped(input).quantityMilli).toBe(7125000n);
        expect(calculateTyped({ ...input, quantity: '7,125' }).quantityMilli).toBe(7125n);
        expect(() => calculate({ ...input, cost: '2,37' })).toThrow();
    });

    it('takes the freight as a total: the same total gives the same price for any quantity split', () => {
        const one = calculate({ cost: '10.00', freight: '100.00', taxPct: '10', marginPct: '20', referencePrice: null, quantity: '3' });
        expect(one.finalCents).toBe(6191n); // ⌈(10,00×3 + 100,00) ÷ (3 × 70%)⌉, sem arredondar o frete por unidade
    });

    it('formats money, percentage and quantity', () => {
        expect(formatMoney(627600n)).toBe('R$ 6.276,00');
        expect(formatMoney(-1100n)).toBe('-R$ 11,00');
        expect(formatMoney(null)).toBe('—');
        expect(formatPercent(2447n)).toBe('24,47%');
        expect(formatPercent(-313n)).toBe('-3,13%');
        expect(formatMilli(400000n)).toBe('400');
        expect(formatMilli(12500n)).toBe('12,5');
    });

    it('rounds the final price UP (P3): 1,00 / 17% / 15% = 1,48 and worth it at that reference', () => {
        const result = calculateTyped({ cost: '1', freight: '0', taxPct: '17', marginPct: '15', referencePrice: '1,48', quantity: '1' });
        expect(result.finalCents).toBe(148n);
        expect(result.netMarginCents).toBe(23n);
        expect(result.verdict).toBe('worth_it');
    });
});

describe('explain (same strings as PriceExplanation::steps in PHP)', () => {
    it('writes the 3 steps of the prototype', () => {
        const steps = explain(calculateTyped(prototype), true);
        expect(steps.step1).toBe('(R$ 11,20 × 400 + R$ 320,00) ÷ (400 × (100% − 8,5% − 15%)) = R$ 15,69');
        expect(steps.step2).toBe('R$ 7.160,00 − R$ 4.800,00 − R$ 608,00 = R$ 1.752,00 · 24,47%');
        expect(steps.step3).toBe('24,47% ≥ 15,00% → Compensa');
    });

    it('hides the margin numbers without Margens and has no steps 2-3 without reference', () => {
        const hidden = explain(calculateTyped(prototype), false);
        expect(hidden.step2).toBeNull();
        expect(hidden.step3).toBe('Compensa');
        expect(JSON.stringify(hidden)).not.toContain('24,47');

        const none = explain(calculateTyped({ ...prototype, referencePrice: '' }), true);
        expect(none.step2).toBeNull();
        expect(none.step3).toBeNull();
    });
});

describe('priceCalculator component contract', () => {
    const texts = {
        worth_it: 'Compensa', not_worth_it: 'Não compensa', no_verdict: 'Sem veredito', verdict_worth_text: 'Supera (:margin).', verdict_not_worth_text: 'Abaixo (:margin).',
        verdict_none_text: 'Informe a referência.', total_for: 'Total para :quantity :unit', out_of_range: 'Passa do limite.', js_invalid: 'Valores inválidos.', js_too_many: 'Acima do limite.',
        how_reference_needed: 'Sem referência.', sum: 'Tributo + margem precisam somar menos de 100%.',
    };

    function mount(values, margins = '1') {
        const component = priceCalculator();
        const bars = Object.fromEntries(['Cost', 'Freight', 'Tax', 'Margin'].map((part) => [`bar${part}`, { style: {} }]));
        component.$root = { dataset: { texts: JSON.stringify(texts), showMargins: margins, unit: 'un' }, elements: Object.fromEntries(Object.entries(values).map(([k, v]) => [k, { value: v }])) };
        component.$refs = bars;
        component.init();

        return { component, bars };
    }

    const form = { cost: '11,20', freight: '320,00', tax_pct: '8,5', margin_pct: '15', reference_price: '17,90', quantity: '400' };

    it('calculates live with every getter the Blade binds to', () => {
        const { component, bars } = mount(form);
        expect(component.finalText).toBe('R$ 15,69');
        expect(component.totalText).toBe('R$ 6.276,00');
        expect(component.totalLabel).toBe('Total para 400 un');
        expect(component.netPercentText).toBe('24,47%');
        expect(component.netTotalText).toBe('R$ 1.752,00');
        expect(component.verdictLabel).toBe('Compensa');
        expect(component.verdictClass).toBe('badge badge-success');
        expect(component.verdictText).toBe('Supera (15,00%).');
        expect(component.marginLegend).toBe('R$ 944,00 · 15,00%');
        expect(component.freightLegend).toBe('R$ 320,00'); // frete total, não por unidade
        expect(component.costFreightText).toBe('R$ 4.800,00');
        expect(component.step3Text).toBe('24,47% ≥ 15,00% → Compensa');
        expect(component.blocked).toBe(false);
        expect(component.noError).toBe(true);
        expect(bars.barCost.style.width).toBe('71.38%');
    });

    it('shows no margin value in the strings when data-show-margins is 0', () => {
        const { component } = mount(form, '0');
        expect(component.marginLegend).toBe('15,00%');
        expect(component.step2Text).toBe('');
        expect(component.step3Text).toBe('Compensa');
    });

    it('blocks saving with the same errors as the server (sum, limit, format) and clears on incomplete input', () => {
        expect(mount({ ...form, tax_pct: '50', margin_pct: '50' }).component.error).toBe(texts.sum);
        expect(mount({ ...form, tax_pct: '49,99', margin_pct: '50,01' }).component.blocked).toBe(true);
        expect(mount({ ...form, cost: '99999999,99', freight: '99999999,99', tax_pct: '50', margin_pct: '49,99', reference_price: '' }).component.error).toBe(texts.out_of_range);
        expect(mount({ ...form, cost: '11,205' }).component.error).toBe(texts.js_invalid);
        expect(mount({ ...form, cost: '100000000' }).component.error).toBe(texts.js_too_many);
        expect(mount({ ...form, cost: '' }).component.error).toBe('');
    });

    it('has no verdict without a reference price', () => {
        const { component } = mount({ ...form, reference_price: '' });
        expect(component.verdictLabel).toBe('Sem veredito');
        expect(component.verdictClass).toBe('badge badge-neutral');
    });

    it('binds in the Blade only properties that exist in the component', () => {
        const blade = readFileSync(resolve(import.meta.dirname, '../../resources/views/calculator/index.blade.php'), 'utf8');
        const { component } = mount(form);
        const used = [...blade.matchAll(/x-(?:text|bind:class|bind:hidden|bind:disabled)="([A-Za-z]+)"/g)].map((match) => match[1]);

        expect(used.length).toBeGreaterThan(15);
        for (const name of used) {
            expect(name in component, name).toBe(true);
        }
        for (const handler of [...blade.matchAll(/x-on:input="([A-Za-z]+)"/g)].map((match) => match[1])) {
            expect(typeof component[handler], handler).toBe('function');
        }
    });
});

describe('composition parts add up to the total shown (REV11-02)', () => {
    const base = { cost: '12,00', freight: '1003,00', taxPct: '15', marginPct: '10', referencePrice: '' };

    it.each(['3', '150', '400', '1000', '3000', '7,5'])('quantity %s: custo + frete + tributo + margem = total', (quantity) => {
        const r = calculateTyped({ ...base, quantity });
        const parts = displayComposition(r);
        expect(parts.cost + parts.freight + parts.tax + parts.margin).toBe(parts.total);
        expect(parts.total).toBe(r.finalTotalCents);
        expect(parts.freight).toBe(r.freightCents);
    });
});

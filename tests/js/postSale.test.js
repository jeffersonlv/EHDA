import { describe, it, expect } from 'vitest';
import fixture from '../Fixtures/post-sale-cases.json' with { type: 'json' };
import { awardedTotal } from '../../resources/js/pricing.js';

// Mesmo arquivo do Pest (PostSaleFixtureTest): o espelho em JS dá os mesmos totais e os mesmos códigos de erro.
it.each(fixture.awarded_total)('$name', ({ input, expected }) => {
    if (expected.error) {
        let error = null;
        try {
            awardedTotal(input.unit_price, input.quantity);
        } catch (e) {
            error = e;
        }
        expect(error).not.toBeNull();
        expect(error.code).toBe(expected.error);

        return;
    }

    expect(awardedTotal(input.unit_price, input.quantity)).toBe(BigInt(expected.total_cents));
});

// Componentes Alpine do M5a (contrato): só lógica de DOM e pricing.js, sem expressões inline (build CSP).
import { resultForm, commitmentItems } from '../../resources/js/components.js';

const fakeRow = ({ result, price = '', quantity = '', locked = '0' }) => {
    const parts = {
        '[data-result]': { value: result },
        '[data-price]': { value: price },
        '[data-na]': { hidden: false },
        '[data-won-field]': { hidden: false },
        '[data-total]': { textContent: '' },
    };

    return { dataset: { quantity, locked }, parts, querySelector: (selector) => parts[selector] ?? null };
};

describe('resultForm', () => {
    it('recomputes the total per item and the summary like the server', () => {
        const rows = [fakeRow({ result: 'won', price: '46,00', quantity: '600.000' }), fakeRow({ result: 'won', price: '17,50', quantity: '1200.000' }), fakeRow({ result: 'lost' }), fakeRow({ result: 'disqualified' })];
        const summary = { textContent: '' };
        const note = { textContent: '' };
        const texts = {
            won_of: 'Venceu :won de :total itens',
            total: 'Total adjudicado: :value',
            na: 'Não se aplica',
            parts: { lost: { one: '1 perdeu', many: '2 perdeu' }, disqualified: { one: '1 desclassificado', many: '2 desclassificados' }, ineligible: { one: '', many: '' }, challenged: { one: '', many: '' } },
            note: { zero: 'bloqueado', one: 'um', many: 'para os 2 itens vencidos.' },
        };
        const form = resultForm();
        form.$root = { dataset: { texts: JSON.stringify(texts) }, querySelectorAll: () => rows, querySelector: (s) => (s === '[data-summary]' ? summary : s === '[data-note]' ? note : null) };
        form.refresh();

        expect(rows[0].parts['[data-total]'].textContent).toBe('R$ 27.600,00');
        expect(rows[1].parts['[data-total]'].textContent).toBe('R$ 21.000,00');
        expect(rows[2].parts['[data-total]'].textContent).toBe('Não se aplica');
        expect(rows[2].parts['[data-won-field]'].hidden).toBe(true);
        expect(rows[0].parts['[data-na]'].hidden).toBe(true);
        expect(summary.textContent).toBe('Venceu 2 de 4 itens · 1 perdeu · 1 desclassificado · Total adjudicado: R$ 48.600,00');
        expect(note.textContent).toBe('para os 2 itens vencidos.');
    });

    it('shows a dash for a won item with an invalid price', () => {
        const rows = [fakeRow({ result: 'won', price: '1,005', quantity: '10' })];
        const form = resultForm();
        form.$root = { dataset: { texts: JSON.stringify({ won_of: ':won/:total', total: ':value', na: '-', parts: {}, note: { zero: 'z', one: 'o', many: 'm' } }) }, querySelectorAll: () => rows, querySelector: () => null };
        form.refresh();

        expect(rows[0].parts['[data-total]'].textContent).toBe('—');
    });
});

describe('commitmentItems', () => {
    it('sums the line totals with the server rounding', () => {
        const line = (price, quantity) => {
            const parts = { '[data-price]': { value: price }, '[data-quantity]': { value: quantity }, '[data-total]': { textContent: '' } };

            return { parts, querySelector: (s) => parts[s] ?? null };
        };
        const lines = [line('46,00', '600'), line('0,01', '0,4')];
        const sum = { textContent: '' };
        const items = commitmentItems();
        items.$refs = { list: { querySelectorAll: () => lines }, sum };
        items.$root = { dataset: {} };
        items.recalc();

        expect(lines[0].parts['[data-total]'].textContent).toBe('R$ 27.600,00');
        expect(lines[1].parts['[data-total]'].textContent).toBe('—');
        expect(sum.textContent).toBe('R$ 27.600,00');
    });
});

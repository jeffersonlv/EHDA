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
        const rows = [fakeRow({ result: 'won', price: '46,00', quantity: '600' }), fakeRow({ result: 'won', price: '17,50', quantity: '1.200' }), fakeRow({ result: 'lost' }), fakeRow({ result: 'disqualified' })];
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

// A01 (item 5): regressão do total que não aparecia. Todos os estados de linha do "Informar resultado".
describe('resultForm: every row state shows its total (A01)', () => {
    const part = { one: '1', many: 'n' };
    const texts = { won_of: ':won/:total', total: ':value', na: 'Não se aplica', parts: { lost: part, disqualified: part, ineligible: part, challenged: part }, note: { zero: 'z', one: 'o', many: 'm' } };
    const totals = (rows) => {
        const form = resultForm();
        form.$root = { dataset: { texts: JSON.stringify(texts) }, querySelectorAll: () => rows, querySelector: () => null };
        form.refresh();

        return rows.map((row) => row.parts['[data-total]'].textContent);
    };

    it.each([
        ['plain price', { price: '46,00', quantity: '600' }, 'R$ 27.600,00'],
        ['price with the R$ prefix', { price: 'R$ 46,00', quantity: '600' }, 'R$ 27.600,00'],
        ['price with R$ and no space', { price: 'r$46,00', quantity: '600' }, 'R$ 27.600,00'],
        ['price with spaces around', { price: '  46,00 ', quantity: '600' }, 'R$ 27.600,00'],
        ['price with a space inside', { price: '4 6,00', quantity: '600' }, 'R$ 27.600,00'],
        ['price with a dot decimal', { price: '17.50', quantity: '1.200' }, 'R$ 21.000,00'],
        ['price with thousands', { price: '1.234,56', quantity: '2.500' }, 'R$ 3.086.400,00'],
        ['fractional quantity', { price: '10,00', quantity: '12,5' }, 'R$ 125,00'],
        ['quantity below one', { price: '99,99', quantity: '0,5' }, 'R$ 50,00'],
        ['quantity with thousands', { price: '17,50', quantity: '1.200' }, 'R$ 21.000,00'],
        ['locked by commitment (hidden result input)', { price: '46,00', quantity: '12,5', locked: '1' }, 'R$ 575,00'],
        ['won without price', { price: '', quantity: '1.000' }, '—'],
        ['not a number', { price: 'US$ 46', quantity: '10' }, '—'],
    ])('%s', (_name, row, expected) => {
        expect(totals([fakeRow({ result: 'won', ...row })])).toEqual([expected]);
    });

    it('is not applicable for lost, disqualified, ineligible, challenged and pending items', () => {
        const rows = ['lost', 'disqualified', 'ineligible', 'challenged', 'pending'].map((result) => fakeRow({ result, price: '46,00', quantity: '10' }));
        expect(totals(rows)).toEqual(Array(5).fill('Não se aplica'));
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

// A03a: "Aplicar a todos" da nota fiscal copia o tributo real do primeiro item; o botão nasce escondido e aparece com JS.
import { invoiceForm } from '../../resources/js/components.js';

describe('invoiceForm', () => {
    const field = (value) => ({ value });
    const make = (fields, apply = { hidden: true, classList: { remove: () => {} } }) => ({
        ...invoiceForm(),
        $root: { querySelectorAll: () => fields },
        $refs: { apply },
    });

    it('copies the first real tax to every item', () => {
        const fields = [field('9,25'), field(''), field('3')];
        make(fields).applyAll();
        expect(fields.map((f) => f.value)).toEqual(['9,25', '9,25', '9,25']);
    });

    it('reveals the button on init and survives a form with no button', () => {
        const apply = { hidden: true, classList: { remove: () => {} } };
        make([], apply).init();
        expect(apply.hidden).toBe(false);
        expect(() => ({ ...invoiceForm(), $refs: {} }).init()).not.toThrow();
    });
});

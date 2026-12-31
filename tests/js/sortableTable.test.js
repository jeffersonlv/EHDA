import { describe, expect, it } from 'vitest';
import { sortableTable } from '../../resources/js/components.js';

// Linha mínima: célula com texto e data-sort-value opcional, como o HTML da tabela.
const cell = (text, sortValue) => ({ textContent: text, dataset: sortValue === undefined ? {} : { sortValue } });
const row = (...cells) => ({ cells });

function table(rows) {
    const body = { rows: [...rows], appendChild(r) { this.rows = [...this.rows.filter((x) => x !== r), r]; } };
    return { tBodies: [body] };
}

function header(index, count) {
    const ths = Array.from({ length: count }, () => ({ attrs: {}, setAttribute(k, v) { this.attrs[k] = v; }, removeAttribute(k) { delete this.attrs[k]; } }));
    const parent = { children: ths };
    return { th: ths[index], parent, ths };
}

describe('sortableTable', () => {
    it('sorts numerically with data-sort-value and toggles direction', () => {
        const rows = [row(cell('R$ 10'), cell('10', '10')), row(cell('R$ 2'), cell('2', '2')), row(cell('—'), cell('—', '')), row(cell('R$ 33'), cell('33', '33'))];
        const t = table(rows);
        const comp = sortableTable();
        comp.$root = t;
        const h = header(1, 2);
        h.th.parentElement = h.parent;

        comp.sort(h.th);
        expect(t.tBodies[0].rows.map((r) => r.cells[1].textContent)).toEqual(['—', '2', '10', '33']);
        expect(h.th.attrs['aria-sort']).toBe('ascending');

        comp.sort(h.th);
        expect(t.tBodies[0].rows.map((r) => r.cells[1].textContent)).toEqual(['33', '10', '2', '—']);
        expect(h.th.attrs['aria-sort']).toBe('descending');
    });
});

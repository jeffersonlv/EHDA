// Busca de produto do item do edital (A01): lógica de filtro/teclado do componente, sem DOM real.
import { describe, expect, it, vi } from 'vitest';
import { productPicker } from '../../resources/js/components.js';

const option = (value, name, type, segment, unit = '') => ({ value, textContent: `${name} · ${type}`, dataset: { name, type, segment, unit } });

function mountPicker(options, selected = '') {
    const select = {
        options: [{ value: '', textContent: 'Selecione', dataset: {} }, ...options],
        value: selected,
        dispatchEvent: vi.fn(),
        get selectedOptions() {
            return this.options.filter((o) => o.value === this.value);
        },
    };
    const picker = productPicker();
    picker.$root = { dataset: { emptyLabel: 'Nenhum produto encontrado.' } };
    picker.$refs = { pickSelect: select, pickInput: { value: '' }, pickList: { replaceChildren: vi.fn(), appendChild: vi.fn(), querySelector: () => null } };
    globalThis.document = { createElement: () => ({ setAttribute: vi.fn(), append: vi.fn(), addEventListener: vi.fn(), style: {} }) };
    globalThis.Event = class {
        constructor(type) {
            this.type = type;
        }
    };

    return picker;
}

const products = [
    option('a', 'Detergente neutro 5 L', 'Produto', 'Limpeza'),
    option('b', 'Papel A4 75 g', 'Produto', 'Papelaria'),
    option('c', 'Limpeza de caixa d’água', 'Serviço', 'Serviços de limpeza'),
];

describe('productPicker', () => {
    it('finds by part of the name, ignoring case and accents', () => {
        const picker = mountPicker(products);
        expect(picker.search('DETERG').map((o) => o.value)).toEqual(['a']);
        expect(picker.search('agua').map((o) => o.value)).toEqual(['c']);
        expect(picker.search('papel a4').map((o) => o.value)).toEqual(['b']);
    });

    it('also finds by segment and type', () => {
        const picker = mountPicker(products);
        expect(picker.search('papelaria').map((o) => o.value)).toEqual(['b']);
        expect(picker.search('serviço').map((o) => o.value)).toEqual(['c']);
    });

    it('lists everything for an empty term or when the field shows the chosen product', () => {
        expect(mountPicker(products).search('').length).toBe(3);
        const chosen = mountPicker(products, 'a');
        expect(chosen.search('Detergente neutro 5 L').length).toBe(3);
    });

    it('returns nothing for an unknown term', () => {
        expect(mountPicker(products).search('xyz')).toEqual([]);
    });

    it('moves with the arrows (wrapping), picks with Enter and closes with Escape', () => {
        const picker = mountPicker(products);
        const key = (k) => ({ key: k, preventDefault: vi.fn(), stopPropagation: vi.fn() });

        picker.$refs.pickInput.value = '';
        picker.keydown(key('ArrowDown'));
        expect(picker.isOpen).toBe(true);
        expect(picker.active).toBe(0);

        picker.keydown(key('ArrowDown'));
        expect(picker.active).toBe(1);
        picker.keydown(key('ArrowUp'));
        picker.keydown(key('ArrowUp'));
        expect(picker.active).toBe(2);

        const enter = key('Enter');
        picker.keydown(enter);
        expect(enter.preventDefault).toHaveBeenCalled();
        expect(picker.$refs.pickSelect.value).toBe('c');
        expect(picker.$refs.pickSelect.dispatchEvent).toHaveBeenCalled();
        expect(picker.isOpen).toBe(false);

        picker.keydown(key('ArrowDown'));
        picker.keydown(key('Escape'));
        expect(picker.isOpen).toBe(false);
        expect(picker.$refs.pickInput.value).toBe('Limpeza de caixa d’água');
    });

    it('does not swallow Enter when the list is closed and exposes the ARIA state', () => {
        const picker = mountPicker(products);
        const enter = { key: 'Enter', preventDefault: vi.fn(), stopPropagation: vi.fn() };
        picker.keydown(enter);
        expect(enter.preventDefault).not.toHaveBeenCalled();
        expect(picker.expanded).toBe('false');
        expect(picker.closed).toBe(true);
        picker.uid = 'p1';
        picker.openList('');
        expect(picker.expanded).toBe('true');
        expect(picker.activeId).toBe('p1-opt-0');
    });

    it('clears the select when the field is emptied and restores the label otherwise', () => {
        const picker = mountPicker(products, 'a');
        picker.sync();
        expect(picker.$refs.pickInput.value).toBe('Detergente neutro 5 L');

        picker.$refs.pickInput.value = 'texto solto';
        picker.leave();
        expect(picker.$refs.pickSelect.value).toBe('a');
        expect(picker.$refs.pickInput.value).toBe('Detergente neutro 5 L');

        picker.$refs.pickInput.value = '  ';
        picker.leave();
        expect(picker.$refs.pickSelect.value).toBe('');
        expect(picker.$refs.pickInput.value).toBe('');
    });
});

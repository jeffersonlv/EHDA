// Seleção com busca (A02): filtro, teclado, opções dependentes e estado vazio, com um DOM mínimo de mentira.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { selectPicker } from '../../resources/js/components.js';

class El {
    constructor(tag = 'div') {
        this.tagName = tag.toUpperCase();
        this.children = [];
        this.attrs = {};
        this.listeners = {};
        this.dataset = {};
        this.style = {};
        this.value = '';
        this.textContent = '';
        this.className = '';
        this.hidden = false;
        this.classList = { add: (c) => { this.className += ` ${c}`; } };
    }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    getAttribute(k) { return this.attrs[k] ?? null; }
    removeAttribute(k) { delete this.attrs[k]; }
    append(...n) { n.forEach((c) => this.appendChild(c)); }
    appendChild(c) { c.parentElement = this; this.children.push(c); this.options = this.tagName === 'SELECT' ? this.children : this.options; }
    replaceChildren() { this.children = []; }
    after(n) { this.sibling = n; }
    remove() { this.removed = true; }
    addEventListener(t, f) { (this.listeners[t] ??= []).push(f); }
    dispatchEvent(e) { (this.listeners[e.type] ?? []).forEach((f) => f(e)); }
    getBoundingClientRect() { return { left: 0, top: 0, bottom: 40, width: 300 }; }
    focus() { this.focused = true; }
}

const makeOption = (value, text, extra = {}) => Object.assign(new El('option'), { value, textContent: text, disabled: false }, extra);

function build(optionList, { selected = '', required = false } = {}) {
    const select = new El('select');
    select.required = required;
    select.multiple = false;
    select.className = 'input';
    select.id = 'f';
    select.classList = { add: (c) => { select.className += ` ${c}`; } };
    optionList.forEach((o) => select.appendChild(o));
    select.value = selected;
    Object.defineProperty(select, 'selectedOptions', { get: () => select.options.filter((o) => o.value === select.value) });
    const doc = { createElement: (t) => new El(t), querySelector: () => null, documentElement: { dataset: { pickerEmpty: 'Nenhum resultado' } } };
    globalThis.Event = class { constructor(type) { this.type = type; } };
    const picker = selectPicker(select, doc);
    picker.mount();
    return { select, picker };
}

const key = (k) => ({ key: k, preventDefault: vi.fn(), stopPropagation: vi.fn() });
const cities = () => [
    makeOption('', 'Todos'),
    makeOption('sp', 'São Paulo'),
    makeOption('bh', 'Belo Horizonte'),
    makeOption('bsb', 'Brasília', { disabled: true }),
    makeOption('cur', 'Curitiba'),
];

afterEach(() => { delete globalThis.MutationObserver; });

describe('selectPicker', () => {
    it('keeps the native select and enhances it', () => {
        const { select, picker } = build(cities());
        expect(select.className).toContain('sr-only');
        expect(select.dataset.pickerReady).toBe('1');
        expect(picker.input.attrs.role).toBe('combobox');
        expect(picker.list.attrs.role).toBe('listbox');
    });

    it('filters ignoring accents and case', () => {
        const { picker } = build(cities());
        expect(picker.search('SAO').map((o) => o.value)).toEqual(['sp']);
        expect(picker.search('brasilia').map((o) => o.value)).toEqual(['bsb']);
        expect(picker.search('belo hor').map((o) => o.value)).toEqual(['bh']);
        expect(picker.search('').length).toBe(5);
    });

    it('filters by the secondary text (data-meta) too', () => {
        const { picker } = build([makeOption('a', 'Papel', { dataset: { meta: 'Papelaria' } }), makeOption('b', 'Cola')]);
        expect(picker.search('papelaria').map((o) => o.value)).toEqual(['a']);
    });

    it('shows the empty state when nothing matches', () => {
        const { picker } = build(cities());
        picker.openList('xyz');
        expect(picker.results).toEqual([]);
        expect(picker.list.children[0].textContent).toBe('Nenhum resultado');
    });

    it('selects with the keyboard, updating the native select and dispatching change', () => {
        const { select, picker } = build(cities());
        const change = vi.fn();
        select.addEventListener('change', change);
        picker.keydown(key('ArrowDown'));
        expect(picker.isOpen).toBe(true);
        picker.keydown(key('ArrowDown'));
        picker.keydown(key('ArrowDown'));
        const enter = key('Enter');
        picker.keydown(enter);
        expect(enter.preventDefault).toHaveBeenCalled();
        expect(select.value).toBe('bh');
        expect(change).toHaveBeenCalledTimes(1);
        expect(picker.input.value).toBe('Belo Horizonte');
        expect(picker.isOpen).toBe(false);
    });

    it('skips disabled options, supports Home/End and closes with Escape', () => {
        const { select, picker } = build(cities());
        picker.openList('');
        picker.keydown(key('End'));
        expect(picker.results[picker.active].value).toBe('cur');
        picker.keydown(key('ArrowUp'));
        expect(picker.results[picker.active].value).toBe('bh');
        picker.keydown(key('Home'));
        expect(picker.results[picker.active].value).toBe('');
        picker.choose(3);
        expect(select.value).toBe('');
        picker.openList('');
        const esc = key('Escape');
        picker.keydown(esc);
        expect(picker.isOpen).toBe(false);
        expect(esc.stopPropagation).toHaveBeenCalled();
    });

    it('does not swallow Enter when closed and exposes ARIA state', () => {
        const { picker } = build(cities());
        const enter = key('Enter');
        picker.keydown(enter);
        expect(enter.preventDefault).not.toHaveBeenCalled();
        expect(picker.input.attrs['aria-expanded']).toBe('false');
        picker.openList('');
        expect(picker.input.attrs['aria-expanded']).toBe('true');
        expect(picker.input.attrs['aria-activedescendant']).toMatch(/-opt-0$/);
    });

    it('respects required placeholders: empty field with placeholder, no empty choice', () => {
        const { picker } = build([makeOption('', 'Selecione'), makeOption('a', 'Alfa')], { required: true });
        expect(picker.input.value).toBe('');
        expect(picker.input.placeholder).toBe('Selecione');
        expect(picker.search('').map((o) => o.value)).toEqual(['a']);
    });

    it('clears an optional select when the field is emptied and restores the label otherwise', () => {
        const { select, picker } = build(cities(), { selected: 'sp' });
        picker.input.value = 'texto solto';
        picker.leave();
        expect(select.value).toBe('sp');
        expect(picker.input.value).toBe('São Paulo');
        picker.input.value = '';
        picker.leave();
        expect(select.value).toBe('');
    });

    it('refreshes when options change (dependent options, quick create)', () => {
        let observed;
        globalThis.MutationObserver = class { constructor(cb) { observed = cb; } observe() {} disconnect() {} };
        const { select, picker } = build(cities(), { selected: 'sp' });
        expect(picker.input.value).toBe('São Paulo');
        select.options.splice(0, select.options.length, makeOption('', 'Todos'), makeOption('rj', 'Rio de Janeiro'));
        select.value = 'rj';
        observed();
        expect(picker.input.value).toBe('Rio de Janeiro');
        picker.openList('');
        expect(picker.results.map((o) => o.value)).toEqual(['', 'rj']);
        select.options.push(makeOption('ssa', 'Salvador'));
        observed();
        expect(picker.results.map((o) => o.value)).toContain('ssa');
        select.disabled = true;
        observed();
        expect(picker.input.disabled).toBe(true);
    });

    it('limits long lists to 100 and counts the rest', () => {
        const many = Array.from({ length: 130 }, (_, i) => makeOption(`p${i}`, `Caneta ${i}`));
        const { picker } = build(many);
        expect(picker.search('caneta')).toHaveLength(100);
        expect(picker.more).toBe(30);
    });

    it('lists optgroup headers', () => {
        const group = new El('optgroup');
        group.label = 'Sudeste';
        const sp = makeOption('sp', 'São Paulo', { parentElement: group });
        const { picker } = build([sp]);
        sp.parentElement = group;
        picker.openList('');
        expect(picker.list.children[0].textContent).toBe('Sudeste');
        expect(picker.list.children[1].attrs.role).toBe('option');
    });
});

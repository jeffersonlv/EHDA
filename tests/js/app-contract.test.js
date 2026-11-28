// Contrato dos componentes Alpine (build CSP): a marcação Blade só referencia o que existe aqui.
import { describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { confirmSubmit, contactList, linkPicker, navDrawer, passwordToggle, userMenu } from '../../resources/js/components.js';

const root = resolve(import.meta.dirname, '../..');
const read = (p) => readFileSync(resolve(root, p), 'utf8');

// Instancia o componente com o mínimo do Alpine ($root, $refs, $nextTick síncrono).
function mount(factory, { dataset = {}, refs = {} } = {}) {
    const component = factory();
    component.$root = { dataset };
    component.$refs = refs;
    component.$nextTick = (fn) => fn();
    return component;
}

describe('navDrawer', () => {
    it('navDrawer opens, closes on Escape and exposes aria-expanded', () => {
        const opener = { focus: vi.fn() };
        const closeButton = { focus: vi.fn() };
        globalThis.document = { activeElement: opener };

        const drawer = mount(navDrawer, { refs: { drawerClose: closeButton } });
        expect(drawer.open).toBe(false);
        expect(drawer.closed).toBe(true);
        expect(drawer.expanded).toBe('false');

        drawer.toggle();
        expect(drawer.open).toBe(true);
        expect(drawer.expanded).toBe('true');
        expect(closeButton.focus).toHaveBeenCalled();

        // x-on:keydown.escape.window="close"
        drawer.close();
        expect(drawer.open).toBe(false);
        expect(drawer.expanded).toBe('false');
        expect(opener.focus).toHaveBeenCalled();

        delete globalThis.document;
    });

    it('closing an already closed drawer does nothing', () => {
        const drawer = mount(navDrawer);
        drawer.close();
        expect(drawer.open).toBe(false);
    });
});

describe('passwordToggle', () => {
    it('passwordToggle switches the input type', () => {
        const toggle = mount(passwordToggle, { dataset: { show: 'Mostrar', hide: 'Ocultar' } });
        expect(toggle.inputType).toBe('password');
        expect(toggle.label).toBe('Mostrar');
        expect(toggle.pressed).toBe('false');

        toggle.toggle();
        expect(toggle.inputType).toBe('text');
        expect(toggle.label).toBe('Ocultar');
        expect(toggle.pressed).toBe('true');
    });
});

describe('userMenu', () => {
    it('toggles and returns focus to the trigger on close', () => {
        const trigger = { focus: vi.fn() };
        const menu = mount(userMenu, { refs: { trigger } });

        menu.toggle();
        expect(menu.expanded).toBe('true');
        menu.close();
        expect(menu.closed).toBe(true);
        expect(trigger.focus).toHaveBeenCalledOnce();
    });
});

describe('confirmSubmit', () => {
    it('cancels the submit when the user does not confirm', () => {
        globalThis.window = { confirm: vi.fn(() => false) };
        const form = mount(confirmSubmit, { dataset: { confirm: 'Excluir?' } });
        const event = { preventDefault: vi.fn() };

        form.ask(event);
        expect(window.confirm).toHaveBeenCalledWith('Excluir?');
        expect(event.preventDefault).toHaveBeenCalled();

        delete globalThis.window;
    });
});

// Elemento mínimo (sem jsdom) para os componentes que manipulam o DOM.
function el({ dataset = {}, attrs = {}, children = [] } = {}) {
    const node = {
        dataset: { ...dataset },
        attrs: { ...attrs },
        children: [...children],
        parent: null,
        checked: false,
        disabled: false,
        value: attrs.value ?? '',
        textContent: '',
        getAttribute: (name) => node.attrs[name] ?? null,
        setAttribute: (name, value) => { node.attrs[name] = value; },
        appendChild: (child) => { child.parent = node; node.children.push(child); return child; },
        remove: () => { if (node.parent) { node.parent.children = node.parent.children.filter((c) => c !== node); } },
        all: () => node.children.flatMap((c) => [c, ...c.all()]),
        querySelectorAll: (selector) => node.all().filter((c) => c.matches(selector)),
        querySelector: (selector) => node.querySelectorAll(selector)[0] ?? null,
        matches: (selector) => selector.split(',').some((part) => {
            const s = part.trim();
            if (s === '[data-item]') return 'item' in node.dataset;
            if (s === '[data-contact]') return 'contact' in node.dataset;
            if (s === 'input[type="radio"]') return node.attrs.type === 'radio';
            if (s === 'input[type="hidden"]') return node.attrs.type === 'hidden';
            if (s === '[data-field]') return 'field' in node.dataset;
            if (s.startsWith('option[value=')) return node.attrs.value === s.slice(14, -2);
            return false;
        }),
        closest: (selector) => {
            let current = node;
            while (current) { if (current.matches(selector)) return current; current = current.parent; }
            return null;
        },
        focus: () => {},
    };
    for (const child of node.children) child.parent = node;
    return node;
}

describe('linkPicker', () => {
    it('adds the selected option as an item with a hidden input and removes it again', () => {
        const option = el({ dataset: { name: 'Brilho Sul' }, attrs: { value: 'uuid-1' } });
        const select = el({ children: [option] });
        select.selectedOptions = [option];
        const list = el();
        const make = () => el({ dataset: { item: '' }, children: [el({ dataset: { field: 'name' } }), el({ attrs: { type: 'hidden' } })] });
        const template = { content: { cloneNode: () => ({ firstElementChild: make() }) } };

        const picker = mount(linkPicker, { refs: { select, list, template } });
        picker.init();
        expect(picker.empty).toBe(true);

        picker.add();
        const item = list.children[0];
        expect(picker.count).toBe(1);
        expect(item.dataset.uuid).toBe('uuid-1');
        expect(item.children[0].textContent).toBe('Brilho Sul');
        expect(item.children[1].value).toBe('uuid-1');
        expect(option.disabled).toBe(true);

        picker.remove({ target: item.children[1] });
        expect(picker.count).toBe(0);
        expect(option.disabled).toBe(false);
    });
});

describe('contactList', () => {
    it('keeps one primary radio checked when rows are removed', () => {
        const radio = (checked) => { const r = el({ attrs: { type: 'radio' } }); r.checked = checked; return r; };
        const rowA = el({ dataset: { contact: '' }, children: [radio(true)] });
        const rowB = el({ dataset: { contact: '' }, children: [radio(false)] });
        const list = el({ children: [rowA, rowB] });

        const contacts = mount(contactList, { refs: { list }, dataset: { next: '2' } });
        contacts.init();
        expect(contacts.count).toBe(2);

        contacts.remove({ target: rowA.children[0] });
        expect(contacts.count).toBe(1);
        expect(rowB.children[0].checked).toBe(true);
        expect(contacts.empty).toBe(false);
    });
});

describe('Blade x Alpine', () => {
    it('every x-data used in Blade is registered in app.js', () => {
        const app = read('resources/js/app.js');
        const walk = (dir) => readdirSync(resolve(root, dir)).flatMap((name) => {
            const path = join(dir, name);
            return statSync(resolve(root, path)).isDirectory() ? walk(path) : [path];
        });
        const files = walk('resources/views').filter((f) => f.endsWith('.blade.php'));
        for (const file of files) {
            for (const [, name] of read(file).matchAll(/x-data="([A-Za-z]+)"/g)) {
                expect(app, `${file}: ${name}`).toContain(`Alpine.data('${name}'`);
            }
        }
    });

    it('Blade bindings only reference plain properties and methods (CSP build)', () => {
        const files = ['components/nav/mobile-bar', 'components/nav/bottom-nav', 'components/nav/drawer', 'components/nav/topbar', 'components/password-input',
            'products/form', 'suppliers/show', 'suppliers/_contact'];
        for (const file of files) {
            const html = read(`resources/views/${file}.blade.php`);
            for (const [, expr] of html.matchAll(/x-(?:on:[a-z.]+|bind:[a-z-]+|text)="([^"]*)"/g)) {
                expect(expr, `${file}: ${expr}`).toMatch(/^[A-Za-z]+$/);
            }
        }
    });
});

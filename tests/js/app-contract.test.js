// Contrato dos componentes Alpine (build CSP): a marcação Blade só referencia o que existe aqui.
import { describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { confirmSubmit, contactList, credentialCopy, documentPicker, linkPicker, navDrawer, overrideSelect, passwordToggle, permissionMatrix, sessionWarning, tenderItems, userMenu } from '../../resources/js/components.js';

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
    it('stops the submit and asks in the page, without window.confirm', () => {
        const form = mount(confirmSubmit, { dataset: { confirm: 'Excluir?' } });
        const event = { preventDefault: vi.fn() };

        form.ask(event);
        expect(event.preventDefault).toHaveBeenCalled();
        expect(form.asking).toBe(true);
        expect(form.message).toBe('Excluir?');
    });

    it('sends the form again only after the user accepts', () => {
        const form = mount(confirmSubmit, { dataset: { confirm: 'Excluir?' } });
        form.$root.requestSubmit = vi.fn();
        form.ask({ preventDefault: vi.fn() });

        form.accept();
        expect(form.asking).toBe(false);
        expect(form.$root.requestSubmit).toHaveBeenCalledTimes(1);

        const second = { preventDefault: vi.fn() };
        form.ask(second);
        expect(second.preventDefault).not.toHaveBeenCalled();
        expect(form.confirmed).toBe(false);
    });

    it('closes without sending when the user cancels', () => {
        const form = mount(confirmSubmit, { dataset: { confirm: 'Excluir?' } });
        form.$root.requestSubmit = vi.fn();
        form.ask({ preventDefault: vi.fn() });

        form.cancel();
        expect(form.asking).toBe(false);
        expect(form.$root.requestSubmit).not.toHaveBeenCalled();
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
            'products/form', 'suppliers/show', 'suppliers/_contact',
            'tenders/form', 'tenders/_item', 'tenders/documents', 'documents/index'];
        for (const file of files) {
            const html = read(`resources/views/${file}.blade.php`);
            for (const [, expr] of html.matchAll(/x-(?:on:[a-z.]+|bind:[a-z-]+|text)="([^"]*)"/g)) {
                expect(expr, `${file}: ${expr}`).toMatch(/^[A-Za-z]+$/);
            }
        }
    });
});

describe('sessionWarning', () => {
    it('shows the warning only for a past date/time different from the saved one', () => {
        const date = { value: '2026-11-27' };
        const time = { value: '09:00' };
        const warn = mount(sessionWarning, { dataset: { now: '2026-11-28T12:00', saved: '' }, refs: { date, time } });
        warn.init();
        expect(warn.past).toBe(true);
        expect(warn.future).toBe(false);

        date.value = '2026-12-01';
        warn.check();
        expect(warn.past).toBe(false);

        const kept = mount(sessionWarning, { dataset: { now: '2026-11-28T12:00', saved: '2026-11-20T09:00' }, refs: { date: { value: '2026-11-20' }, time: { value: '09:00' } } });
        kept.init();
        expect(kept.past).toBe(false);
    });
});

describe('tenderItems', () => {
    it('numbers new rows as max + 1, keeps locked rows and fills the unit from the product', () => {
        const rows = [];
        const makeRow = (number, locked = false) => {
            const numberInput = { value: String(number) };
            const unit = { value: '', dataset: { auto: '' } };
            const row = {
                dataset: locked ? { locked: '1' } : {},
                querySelector: (sel) => (sel === '[data-number]' ? numberInput : sel === '[data-unit-input]' ? unit : null),
                remove: () => rows.splice(rows.indexOf(row), 1),
            };
            row.unit = unit;
            return row;
        };
        rows.push(makeRow(1), makeRow(7, true));
        const list = { querySelectorAll: () => rows, appendChild: () => rows.push(makeRow(0)) };
        const fragmentNumber = { value: '' };
        const template = { content: { cloneNode: () => ({ querySelectorAll: () => [], querySelector: () => fragmentNumber }) } };
        const items = mount(tenderItems, { dataset: { next: '2' }, refs: { list, template } });
        items.init();

        items.add();
        expect(fragmentNumber.value).toBe('8');
        expect(items.count).toBe(3);

        items.remove({ target: { closest: () => rows[1] } });
        expect(items.count).toBe(3);
        items.remove({ target: { closest: () => rows[0] } });
        expect(items.count).toBe(2);

        const row = makeRow(2);
        items.fillUnit({ target: { closest: () => row, selectedOptions: [{ dataset: { unit: 'Galão' } }] } });
        expect(row.unit.value).toBe('Galão');
        row.unit.value = 'Caixa';
        items.fillUnit({ target: { closest: () => row, selectedOptions: [{ dataset: { unit: 'Pacote' } }] } });
        expect(row.unit.value).toBe('Caixa');
    });
});

describe('documentPicker', () => {
    it('filters by text and counts the selected documents for the submit label', () => {
        const option = (search, checked) => ({ dataset: { search }, hidden: false, querySelector: () => ({ checked }) });
        const options = [option('CND Federal', true), option('Alvará 2026', false), option('Balanço', true)];
        const none = { hidden: true };
        const dialog = { showModal: vi.fn(), close: vi.fn() };
        const search = { value: '', focus: vi.fn() };
        const picker = mount(documentPicker, {
            dataset: { labelNone: 'Vincular documentos', labelOne: 'Vincular 1 documento', labelCount: 'Vincular :count documentos' },
            refs: { dialog, search, none, list: { querySelectorAll: () => options } },
        });

        picker.open();
        expect(dialog.showModal).toHaveBeenCalled();
        expect(picker.submitLabel).toBe('Vincular documentos');
        expect(picker.nothingSelected).toBe(true);

        picker.count();
        expect(picker.submitLabel).toBe('Vincular 2 documentos');

        search.value = 'alv';
        picker.filter();
        expect(options.map((o) => o.hidden)).toEqual([true, false, true]);
        expect(none.hidden).toBe(true);
        search.value = 'zzz';
        picker.filter();
        expect(none.hidden).toBe(false);

        picker.close();
        expect(dialog.close).toHaveBeenCalled();
    });
});

describe('M6b settings components', () => {
    const box = (action, checked) => ({ type: 'checkbox', checked, dataset: { action } });
    const row = (boxes) => ({
        querySelector: (selector) => boxes.find((b) => selector.includes(`"${b.dataset.action}"`)) ?? null,
        querySelectorAll: () => boxes,
    });

    it('permissionMatrix turns Ver on with any other action and keeps it on while another is checked', () => {
        const view = box('view', false);
        const create = box('create', true);
        const tr = row([view, create]);
        create.closest = () => tr;
        view.closest = () => tr;
        const matrix = mount(permissionMatrix);

        matrix.changed({ target: create });
        expect(view.checked).toBe(true);

        view.checked = false;
        matrix.changed({ target: view });
        expect(view.checked).toBe(true);

        create.checked = false;
        view.checked = false;
        matrix.changed({ target: view });
        expect(view.checked).toBe(false);
    });

    it('permissionMatrix checks and clears every enabled box', () => {
        const boxes = [box('view', false), box('create', true)];
        const matrix = mount(permissionMatrix);
        matrix.$root = { querySelectorAll: () => boxes, dataset: {} };

        matrix.checkAll();
        expect(boxes.every((b) => b.checked)).toBe(true);
        matrix.clearAll();
        expect(boxes.some((b) => b.checked)).toBe(false);
    });

    it('overrideSelect paints the select by its value', () => {
        const select = mount(overrideSelect);
        select.$root = { value: 'deny', dataset: { effect: 'inherit' } };
        select.paint();
        expect(select.$root.dataset.effect).toBe('deny');
    });

    it('credentialCopy copies the secret once and exposes the label', async () => {
        const writeText = vi.fn().mockResolvedValue();
        vi.stubGlobal('navigator', { clipboard: { writeText } });
        const copy = mount(credentialCopy, { dataset: { copy: 'Copiar', copied: 'Copiado' }, refs: { secret: { textContent: ' Abc123xyz ' } } });

        expect(copy.label).toBe('Copiar');
        await copy.copy();
        expect(writeText).toHaveBeenCalledWith('Abc123xyz');
        expect(copy.label).toBe('Copiado');
        expect(copy.status).toBe('Copiado');
    });

    it('registers every settings component in app.js and uses them in the views', () => {
        const app = read('resources/js/app.js');
        for (const name of ['permissionMatrix', 'overrideSelect', 'credentialCopy']) {
            expect(app).toContain(`Alpine.data('${name}'`);
        }
        expect(read('resources/views/components/settings/permission-matrix.blade.php')).toContain('x-data="permissionMatrix"');
        expect(read('resources/views/components/settings/credential-box.blade.php')).toContain('x-data="credentialCopy"');
        expect(read('resources/views/components/settings/override-matrix.blade.php')).toContain('x-data="overrideSelect"');
    });
});

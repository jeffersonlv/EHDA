// Contrato dos componentes Alpine (build CSP): a marcação Blade só referencia o que existe aqui.
import { describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { confirmSubmit, navDrawer, passwordToggle, userMenu } from '../../resources/js/components.js';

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

describe('Blade x Alpine', () => {
    it('every x-data used in Blade is registered in app.js', () => {
        const app = read('resources/js/app.js');
        const files = [
            'resources/views/components/layouts/shell.blade.php',
            'resources/views/components/nav/topbar.blade.php',
            'resources/views/components/password-input.blade.php',
            'resources/views/components/confirm-form.blade.php',
        ];
        for (const file of files) {
            for (const [, name] of read(file).matchAll(/x-data="([A-Za-z]+)"/g)) {
                expect(app, `${file}: ${name}`).toContain(`Alpine.data('${name}'`);
            }
        }
    });

    it('Blade bindings only reference plain properties and methods (CSP build)', () => {
        const files = ['nav/mobile-bar', 'nav/bottom-nav', 'nav/drawer', 'nav/topbar', 'password-input'];
        for (const file of files) {
            const html = read(`resources/views/components/${file}.blade.php`);
            for (const [, expr] of html.matchAll(/x-(?:on:[a-z.]+|bind:[a-z-]+|text)="([^"]*)"/g)) {
                expect(expr, `${file}: ${expr}`).toMatch(/^[A-Za-z]+$/);
            }
        }
    });
});

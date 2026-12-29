import { describe, it, expect } from 'vitest';
import { countActiveFilters, filterBar } from '../../resources/js/components.js';

// Forms falsos: só o necessário para countActiveFilters (querySelectorAll + campos).
const field = (name, value, extra = {}) => ({
    name,
    value,
    type: extra.type ?? 'text',
    checked: extra.checked ?? false,
    options: extra.options ?? [],
    dataset: {
        ...(extra.group ? { filterGroup: extra.group } : {}),
        ...(extra.default !== undefined ? { filterDefault: extra.default } : {}),
    },
    hasAttribute: (attr) => attr === 'data-filter-ignore' && Boolean(extra.ignore),
});
const formWith = (...fields) => ({ querySelectorAll: () => fields });

describe('barra de filtros recolhível', () => {
    it('começa recolhida e alterna', () => {
        const bar = filterBar();
        expect(bar.isCollapsed()).toBe(true);
        bar.toggle();
        expect(bar.isExpanded()).toBe(true);
    });

    it('conta 0 quando nada está preenchido', () => {
        expect(countActiveFilters(formWith(field('q', ''), field('sphere', '')))).toBe(0);
    });

    it('conta 1 para um filtro por nome', () => {
        expect(countActiveFilters(formWith(field('q', 'Prefeitura'), field('state', '')))).toBe(1);
    });

    it('conta de/até como um único filtro de data, somado aos demais', () => {
        const form = formWith(
            field('q', 'Prefeitura'),
            field('from', '2026-01-01', { group: 'date' }),
            field('to', '2026-02-01', { group: 'date' }),
        );
        expect(countActiveFilters(form)).toBe(2);
    });

    it('ignora botões, campos ocultos e campos marcados com data-filter-ignore', () => {
        const form = formWith(
            field('_token', 'abc', { type: 'hidden' }),
            field('go', 'Filtrar', { type: 'submit' }),
            field('period', '7', { ignore: true }),
        );
        expect(countActiveFilters(form)).toBe(0);
    });

    it('conta checkbox só quando marcado', () => {
        expect(countActiveFilters(formWith(field('include_unknown', '1', { type: 'checkbox', checked: false })))).toBe(0);
        expect(countActiveFilters(formWith(field('include_unknown', '1', { type: 'checkbox', checked: true })))).toBe(1);
    });

    it('conta select múltiplo quando há alguma opção marcada', () => {
        const none = [{ selected: false }, { selected: false }];
        const some = [{ selected: false }, { selected: true }];
        expect(countActiveFilters(formWith(field('modality[]', '', { type: 'select-multiple', options: none })))).toBe(0);
        expect(countActiveFilters(formWith(field('modality[]', '', { type: 'select-multiple', options: some })))).toBe(1);
    });

    it('mín. e máx. de valor contam como um filtro', () => {
        const form = formWith(
            field('min_value', '100', { group: 'value' }),
            field('max_value', '900', { group: 'value' }),
        );
        expect(countActiveFilters(form)).toBe(1);
    });

    it('valor igual ao padrão da tela (mês corrente) não conta', () => {
        expect(countActiveFilters(formWith(field('mes', '2026-12', { default: '2026-12' })))).toBe(0);
        expect(countActiveFilters(formWith(field('mes', '2026-10', { default: '2026-12' })))).toBe(1);
    });

    it('ignora espaços em branco', () => {
        expect(countActiveFilters(formWith(field('q', '   ')))).toBe(0);
    });
});

describe('quebra de linha da barra de filtros', () => {
    const child = (bottom, { toggle = false } = {}) => ({
        classList: { contains: (c) => toggle && c === 'filter-toggle' },
        getClientRects: () => [{}],
        getBoundingClientRect: () => ({ bottom }),
    });
    const barWith = (...children) => {
        const attrs = new Set();
        return {
            children,
            toggleAttribute: (name, on) => (on ? attrs.add(name) : attrs.delete(name)),
            hasWraps: () => attrs.has('data-wraps'),
        };
    };
    const bind = (bar, collapsed) => {
        const component = filterBar();
        component.$el = bar;
        component.expanded = !collapsed;
        return component;
    };

    it('não marca quebra quando todos os campos estão na mesma linha', () => {
        const bar = barWith(child(100), child(100), child(100.5), child(100, { toggle: true }));
        const component = bind(bar, false);
        component.measure();
        expect(component.wraps).toBe(false);
        expect(bar.hasWraps()).toBe(false);
    });

    it('marca quebra quando algum campo fica numa linha abaixo', () => {
        const bar = barWith(child(100), child(100), child(150));
        const component = bind(bar, false);
        component.measure();
        expect(component.wraps).toBe(true);
        expect(bar.hasWraps()).toBe(true);
    });

    it('com a barra recolhida mantém o último resultado, pois os campos estão ocultos', () => {
        const bar = barWith(child(100), child(150));
        const component = bind(bar, false);
        component.measure();
        component.toggle();
        bar.children = [child(0, { toggle: true })];
        component.measure();
        expect(component.wraps).toBe(true);
    });
});

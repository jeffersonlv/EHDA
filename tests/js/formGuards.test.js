// Rascunho de formulário (padrões de UX, 2.6): coleta sem senha/arquivo e restaura só campos vazios.
import { describe, expect, it } from 'vitest';
import { collectDraft, isWriteForm, restoreDraft } from '../../resources/js/forms.js';

const field = (name, type, value = '', extra = {}) => ({ name, type, value, tagName: type === 'select' ? 'SELECT' : 'INPUT', checked: false, ...extra });
const form = (elements, attrs = {}) => ({
    elements,
    getAttribute: (name) => attrs[name] ?? null,
    querySelector: () => null,
});

describe('collectDraft', () => {
    it('keeps text fields and checked boxes, drops passwords, files, hidden and selects', () => {
        const f = form([
            field('name', 'text', 'Pregão 12/2026'),
            field('password', 'password', 'secret'),
            field('current_password', 'password', 'secret'),
            field('attachment', 'file', ''),
            field('_token', 'hidden', 'abc'),
            field('public_body', 'select', 'uuid-1'),
            field('confirm_past_session', 'checkbox', '1', { checked: true }),
        ]);

        expect(collectDraft(f)).toEqual([
            { n: 'name', v: 'Pregão 12/2026', c: null },
            { n: 'confirm_past_session', v: '1', c: true },
        ]);
    });
});

describe('restoreDraft', () => {
    it('fills only empty fields, so server-rendered values win', () => {
        const name = field('name', 'text', '');
        const object = field('object', 'text', 'Valor do servidor');
        const f = form([name, object]);

        const restored = restoreDraft(f, [
            { n: 'name', v: 'Pregão 12/2026', c: null },
            { n: 'object', v: 'Valor antigo', c: null },
        ]);

        expect(restored).toBe(1);
        expect(name.value).toBe('Pregão 12/2026');
        expect(object.value).toBe('Valor do servidor');
    });

    it('restores checkbox state for the matching value', () => {
        const box = field('confirm_past_session', 'checkbox', '1', { checked: false });
        restoreDraft(form([box]), [{ n: 'confirm_past_session', v: '1', c: true }]);
        expect(box.checked).toBe(true);
    });
});

describe('isWriteForm', () => {
    it('treats POST and spoofed DELETE as write, GET as not', () => {
        expect(isWriteForm(form([], { method: 'POST' }))).toBe(true);
        expect(isWriteForm(form([], { method: 'GET' }))).toBe(false);
        const spoofed = { ...form([], { method: 'POST' }), querySelector: () => ({ value: 'DELETE' }) };
        expect(isWriteForm(spoofed)).toBe(true);
    });
});

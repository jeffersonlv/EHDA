// Envio sem recarregar (inline-submit.js): só a decisão de "há erro" é testada aqui, sem DOM real.
import { describe, expect, it } from 'vitest';
import { hasFormErrors, isSamePage } from '../../resources/js/inline-submit.js';

// Simula document.querySelector: devolve um elemento quando o seletor pedido é um dos marcados.
const docWith = (matches) => ({
    querySelector: (selector) => (matches.includes(selector) ? { selector } : null),
});

const SELECTOR = '[aria-invalid="true"], .field-error, .alert-err';

describe('hasFormErrors', () => {
    it('is true when the server marked a field as invalid', () => {
        expect(hasFormErrors(docWith([SELECTOR]))).toBe(true);
    });

    it('is false for a clean page (success or plain render)', () => {
        expect(hasFormErrors(docWith([]))).toBe(false);
    });
});

describe('isSamePage', () => {
    it('is true when the server sends the user back to the same page', () => {
        expect(isSamePage('https://app.test/tenders/abc/edit', 'https://app.test/tenders/abc/edit')).toBe(true);
    });

    it('ignores the query string: same page with other filters', () => {
        expect(isSamePage('https://app.test/quotes?page=2', 'https://app.test/quotes')).toBe(true);
    });

    it('is false when the server redirects to another page', () => {
        expect(isSamePage('https://app.test/tenders/abc/edit', 'https://app.test/tenders/abc')).toBe(false);
    });

    it('is false when the URL cannot be read', () => {
        expect(isSamePage('not a url :::', 'https://app.test/x')).toBe(false);
    });
});

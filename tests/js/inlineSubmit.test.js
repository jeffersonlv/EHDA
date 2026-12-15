// Envio sem recarregar (inline-submit.js): só a decisão de "há erro" é testada aqui, sem DOM real.
import { describe, expect, it } from 'vitest';
import { hasFormErrors } from '../../resources/js/inline-submit.js';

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

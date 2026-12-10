// Cadastro rápido do edital (A01): um envio por vez.
import { describe, expect, it, vi } from 'vitest';
import { quickCreate } from '../../resources/js/components.js';

describe('quickCreate: um envio por vez (REV10-08)', () => {
    it('ignores a second submit while one runs and re-enables the buttons after', async () => {
        const buttons = [{ disabled: false }, { disabled: false }];
        const form = { querySelectorAll: () => buttons };
        const qc = quickCreate();
        let release;
        const first = qc.lock(form, () => new Promise((resolve) => { release = resolve; }));
        expect(buttons.every((b) => b.disabled)).toBe(true);
        const send = vi.fn();
        expect(await qc.lock(form, send)).toBeNull();
        expect(send).not.toHaveBeenCalled();
        release('ok');
        expect(await first).toBe('ok');
        expect(buttons.some((b) => b.disabled)).toBe(false);
        expect(qc.busy).toBe(false);
    });

    it('recarrega a página quando a sessão expirou (419), em vez de mostrar erro genérico', async () => {
        const reload = vi.fn();
        const previous = globalThis.window;
        globalThis.window = { location: { reload } };
        try {
            const form = { querySelectorAll: () => [] };
            const qc = quickCreate();
            expect(await qc.lock(form, async () => ({ ok: false, status: 419, body: {} }))).toBeNull();
            expect(reload).toHaveBeenCalledTimes(1);
            expect(qc.busy).toBe(false);
        } finally {
            globalThis.window = previous;
        }
    });
});

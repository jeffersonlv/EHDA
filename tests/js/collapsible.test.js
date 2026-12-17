import { describe, it, expect } from 'vitest';
import { collapsible } from '../../resources/js/components.js';

// Sanfona do pós-venda e de documentos: começa aberta, alterna e abre só o bloco pedido pela badge.
describe('sanfona de bloco', () => {
    it('começa aberta e alterna', () => {
        const block = collapsible('purchases');
        expect(block.isExpanded()).toBe(true);
        expect(block.isCollapsed()).toBe(false);

        block.toggle();
        expect(block.isCollapsed()).toBe(true);

        block.toggle();
        expect(block.isExpanded()).toBe(true);
    });

    it('reveal abre só o bloco cujo id foi pedido', () => {
        const purchases = collapsible('purchases');
        const invoices = collapsible('invoices');
        purchases.toggle();
        invoices.toggle();

        invoices.reveal({ detail: 'invoices' });
        expect(invoices.isExpanded()).toBe(true);
        expect(purchases.isCollapsed()).toBe(true);
    });
});

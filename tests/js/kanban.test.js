import { describe, it, expect } from 'vitest';
import { cardBelow } from '../../resources/js/kanban.js';

// Cartões de 40 px, um embaixo do outro.
const cards = [0, 50, 100].map((top) => ({ top, getBoundingClientRect: () => ({ top, height: 40 }) }));

describe('lugar do cartão solto no Kanban', () => {
    it('fica acima do primeiro cartão cujo meio está abaixo do cursor', () => {
        expect(cardBelow(cards, 5)).toBe(cards[0]);
        expect(cardBelow(cards, 30)).toBe(cards[1]);
        expect(cardBelow(cards, 75)).toBe(cards[2]);
    });

    it('vai para o fim quando está abaixo de todos ou a coluna está vazia', () => {
        expect(cardBelow(cards, 130)).toBeNull();
        expect(cardBelow([], 10)).toBeNull();
    });
});

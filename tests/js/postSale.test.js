import { it, expect } from 'vitest';
import fixture from '../Fixtures/post-sale-cases.json' with { type: 'json' };
import { awardedTotal } from '../../resources/js/pricing.js';

// Mesmo arquivo do Pest (PostSaleFixtureTest): o espelho em JS dá os mesmos totais e os mesmos códigos de erro.
it.each(fixture.awarded_total)('$name', ({ input, expected }) => {
    if (expected.error) {
        let error = null;
        try {
            awardedTotal(input.unit_price, input.quantity);
        } catch (e) {
            error = e;
        }
        expect(error).not.toBeNull();
        expect(error.code).toBe(expected.error);

        return;
    }

    expect(awardedTotal(input.unit_price, input.quantity)).toBe(BigInt(expected.total_cents));
});

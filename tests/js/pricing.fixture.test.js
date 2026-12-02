import { it, expect } from 'vitest';
import fixture from '../Fixtures/price-calculator-cases.json' with { type: 'json' };
import { calculate } from '../../resources/js/pricing.js';

const keyMapping = {
    final_cents: 'finalCents',
    tax_at_final_cents: 'taxAtFinalCents',
    margin_at_final_cents: 'marginAtFinalCents',
    final_total_cents: 'finalTotalCents',
    tax_at_reference_cents: 'taxAtReferenceCents',
    net_margin_cents: 'netMarginCents',
    net_margin_bp: 'netMarginBp',
    net_margin_total_cents: 'netMarginTotalCents',
};

const toInput = (input) => ({
    cost: input.cost,
    freight: input.freight,
    taxPct: input.tax_pct,
    marginPct: input.margin_pct,
    referencePrice: input.reference_price,
    quantity: input.quantity,
});

it.each(fixture.cases)('$name', ({ input, expected }) => {
    if (expected.error) {
        let error = null;
        try {
            calculate(toInput(input));
        } catch (e) {
            error = e;
        }
        expect(error).not.toBeNull();
        expect(error.code).toBe(expected.error);

        return;
    }

    const result = calculate(toInput(input));

    for (const [key, resultKey] of Object.entries(keyMapping)) {
        if (expected[key] === null) {
            expect(result[resultKey]).toBeNull();
        } else {
            expect(result[resultKey]).toBe(BigInt(expected[key]));
        }
    }

    expect(result.verdict).toBe(expected.verdict);
});

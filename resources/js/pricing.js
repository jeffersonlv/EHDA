// Espelho em JS de App\Support\Pricing\PriceCalculator (M4, 2.1): só inteiros (BigInt), sem Math.round.
// Mesmos vetores do PHP (tests/Fixtures/price-calculator-cases.json). O servidor decide; isto é a prévia ao vivo.

export const BASIS = 10000n;
export const MAX_FINAL_CENTS = 99999999999999n;
const MAX_INT64 = 9223372036854775807n;

export class PricingError extends Error {
    constructor(code, field = null) {
        super(code);
        this.code = code;
        this.field = field;
    }
}

const invalid = (field) => new PricingError('invalid_input', field);

const abs = (n) => (n < 0n ? -n : n);

// Meio-para-cima simétrico (igual ao Money::roundDiv do PHP): 2,5 → 3; −312,5 → −313.
export function roundDiv(n, d) {
    if (d === 0n) {
        throw new PricingError('division_by_zero');
    }
    const quotient = (2n * abs(n) + abs(d)) / (2n * abs(d));

    return n < 0n === d < 0n ? quotient : -quotient;
}

// Teto (n ≥ 0, d > 0): só o valor final.
export function ceilDiv(n, d) {
    return (n + d - 1n) / d;
}

// Unitário (centavos) × quantidade (milésimos); null se passar do inteiro de 64 bits do servidor.
export function multiplyMilli(cents, milli) {
    if (cents === 0n || milli === 0n) {
        return 0n;
    }
    if (abs(cents) > (MAX_INT64 - 1000n) / (2n * milli)) {
        return null;
    }

    return roundDiv(cents * milli, 1000n);
}

// Entrada brasileira (REV3-03/REV4-07), espelho de App\Support\BrazilianNumber::tryParse: "1.234,5" → "1234.5";
// "1.234" → "1234" (milhar); "0.5"/"1234.5" → decimal como veio; inválido → null. Fixture: tests/Fixtures/br-number-cases.json.
export function parseNumber(value) {
    const text = String(value ?? '').replace(/\s+/g, '');
    let m = /^(-?)(\d+|[1-9]\d{0,2}(?:\.\d{3})+),(\d+)$/.exec(text);
    if (m) {
        return `${m[1]}${m[2].replace(/\./g, '')}.${m[3]}`;
    }
    if (/^-?\d+$/.test(text) || (/^-?\d+\.\d+$/.test(text) && !/^-?[1-9]\d{0,2}\.\d{3}$/.test(text))) {
        return text;
    }
    m = /^(-?)([1-9]\d{0,2}(?:\.\d{3})+)$/.exec(text);

    return m ? `${m[1]}${m[2].replace(/\./g, '')}` : null;
}

// Mesmo texto que o servidor leria; inválido devolve o texto sem espaços (a validação rejeita).
export function normalize(value) {
    const text = String(value ?? '').replace(/\s+/g, '');

    return parseNumber(text) ?? text;
}

// Decimal com até `decimals` casas → inteiro escalado; null se inválido (a entrada nunca é arredondada).
export function scaled(value, decimals) {
    const match = new RegExp(`^(\\d{1,12})(?:\\.(\\d{1,${decimals}}))?$`).exec(normalize(value));
    if (!match) {
        return null;
    }

    return BigInt(match[1]) * 10n ** BigInt(decimals) + BigInt((match[2] ?? '').padEnd(decimals, '0') || '0');
}

export const parseMoney = (value) => scaled(value, 2);
export const parsePercent = (value) => scaled(value, 2);
export const parseQuantity = (value) => scaled(value, 3);

export function formatMoney(cents) {
    if (cents === null || cents === undefined) {
        return '—';
    }
    const negative = cents < 0n;
    const value = abs(cents);
    const int = (value / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return `${negative ? '-' : ''}R$ ${int},${(value % 100n).toString().padStart(2, '0')}`;
}

export function formatPercent(bp) {
    if (bp === null || bp === undefined) {
        return '—';
    }
    const value = abs(bp);
    const int = (value / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return `${bp < 0n ? '-' : ''}${int},${(value % 100n).toString().padStart(2, '0')}%`;
}

// Quantidade em milésimos sem zeros à direita ("400", "12,5").
export function formatMilli(milli) {
    const frac = (milli % 1000n).toString().padStart(3, '0').replace(/0+$/, '');
    const int = (milli / 1000n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return int + (frac === '' ? '' : `,${frac}`);
}

// Percentual digitado, como digitado ("8,5%").
export function formatTyped(bp) {
    const value = abs(bp);
    const frac = (value % 100n).toString().padStart(2, '0').replace(/0+$/, '');

    return `${(value / 100n).toString()}${frac === '' ? '' : `,${frac}`}%`;
}

/**
 * @param {{cost: string, freight: string, taxPct: string, marginPct: string, referencePrice?: string|null, quantity: string}} input
 * Lança PricingError (Error com `code` 'invalid_input' | 'price_out_of_range' e `field`).
 */
export function calculate(input) {
    const cost = parseMoney(input.cost) ?? (() => { throw invalid('cost'); })();
    const freight = parseMoney(input.freight) ?? (() => { throw invalid('freight'); })();
    const tax = parsePercent(input.taxPct) ?? (() => { throw invalid('tax_pct'); })();
    const margin = parsePercent(input.marginPct) ?? (() => { throw invalid('margin_pct'); })();
    const quantity = parseQuantity(input.quantity) ?? (() => { throw invalid('quantity'); })();
    const hasReference = input.referencePrice !== null && input.referencePrice !== undefined && String(input.referencePrice).trim() !== '';
    const reference = hasReference ? (parseMoney(input.referencePrice) ?? (() => { throw invalid('reference_price'); })()) : null;

    if (cost <= 0n) {
        throw invalid('cost');
    }
    if (reference !== null && reference <= 0n) {
        throw invalid('reference_price');
    }
    if (quantity <= 0n) {
        throw invalid('quantity');
    }

    const divisor = BASIS - tax - margin;
    if (divisor <= 0n) {
        throw invalid('margin_pct');
    }

    const base = cost + freight;
    const final = ceilDiv(base * BASIS, divisor);
    if (final > MAX_FINAL_CENTS) {
        throw new PricingError('price_out_of_range');
    }

    const taxAtFinal = roundDiv(final * tax, BASIS);
    let taxAtReference = null;
    let netMargin = null;
    let netBp = null;
    let netTotal = null;
    let verdict = null;

    if (reference !== null) {
        taxAtReference = roundDiv(reference * tax, BASIS);
        netMargin = reference - base - taxAtReference;
        netBp = roundDiv(netMargin * BASIS, reference);
        netTotal = multiplyMilli(netMargin, quantity);
        verdict = netBp >= margin ? 'worth_it' : 'not_worth_it';
    }

    return {
        costCents: cost,
        freightCents: freight,
        taxBp: tax,
        marginBp: margin,
        referenceCents: reference,
        quantityMilli: quantity,
        finalCents: final,
        taxAtFinalCents: taxAtFinal,
        marginAtFinalCents: final - base - taxAtFinal,
        finalTotalCents: multiplyMilli(final, quantity),
        taxAtReferenceCents: taxAtReference,
        netMarginCents: netMargin,
        netMarginBp: netBp,
        netMarginTotalCents: netTotal,
        verdict,
    };
}

const LABELS = { worth_it: 'Compensa', not_worth_it: 'Não compensa' };

/**
 * Mesmo exemplo numérico de App\Support\Pricing\PriceExplanation::steps() (as 3 etapas do bloco "Como o cálculo é feito").
 * `labels` traz os rótulos traduzidos do veredito (padrão: pt-BR).
 */
export function explain(result, showMargins, labels = LABELS) {
    const base = result.costCents + result.freightCents;
    const divisor = BASIS - result.taxBp - result.marginBp;
    const step1 = `(${formatMoney(result.costCents)} + ${formatMoney(result.freightCents)}) ÷ (100% − ${formatTyped(result.taxBp)} − ${formatTyped(result.marginBp)}) = ${formatMoney(base)} ÷ ${formatPercent(divisor)} = ${formatMoney(result.finalCents)}`;

    if (result.verdict === null) {
        return { step1, step2: null, step3: null };
    }

    const step2 = showMargins
        ? `${formatMoney(result.referenceCents)} − ${formatMoney(base)} − ${formatMoney(result.taxAtReferenceCents)} = ${formatMoney(result.netMarginCents)} · ${formatPercent(result.netMarginBp)}`
        : null;
    const label = labels[result.verdict];
    const step3 = showMargins
        ? `${formatPercent(result.netMarginBp)} ${result.verdict === 'worth_it' ? '≥' : '<'} ${formatPercent(result.marginBp)} → ${label}`
        : label;

    return { step1, step2, step3 };
}

// Total adjudicado / valor do item de empenho (M5a, R1/R2): preço (centavos) × quantidade (milésimos), meio-para-cima.
// Espelho de App\Support\PostSale\AwardedTotal; erros: invalid_input, out_of_range, zero_value (vetores em tests/Fixtures/post-sale-cases.json).
// Preço digitado pode vir com o prefixo "R$" (espelho de BrazilianNumber::parseMoney).
export const stripCurrency = (value) => String(value ?? '').replace(/^\s*R\$\s*/i, '');

export function awardedTotal(unitPrice, quantity) {
    const cents = scaled(stripCurrency(unitPrice), 2);
    const milli = scaled(quantity, 3);
    if (cents === null || milli === null) {
        throw new PricingError('invalid_input');
    }
    const total = multiplyMilli(cents, milli);
    if (total === null || total > MAX_FINAL_CENTS) {
        throw new PricingError('out_of_range');
    }
    if (total < 1n) {
        throw new PricingError('zero_value');
    }

    return total;
}

// Espelho em JS de App\Support\Pricing\PriceCalculator (M4, 2.1): só inteiros (BigInt), sem Math.round.
// Mesmos vetores do PHP (tests/Fixtures/price-calculator-cases.json). O servidor decide; isto é a prévia ao vivo.

export const BASIS = 10000n;
export const MAX_FINAL_CENTS = 99999999999999n;
export const MAX_INPUT_CENTS = 9999999999n;
export const MAX_QUANTITY_MILLI = 9999999999999n;
const MAX_EXACT_TOTAL = 9007199254740991n;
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

// Decimal CANÔNICO (ponto, sem milhar, sem sinal) → inteiro escalado; null se inválido. Espelho de Money::scaled:
// o PriceCalculator do servidor só recebe canônico ("7.125" são 7,125); o que a pessoa digita passa antes por calculateTyped.
export function canonical(value, decimals) {
    const match = new RegExp(`^(\\d{1,12})(?:\\.(\\d{1,${decimals}}))?$`).exec(String(value ?? ''));
    if (!match) {
        return null;
    }

    return BigInt(match[1]) * 10n ** BigInt(decimals) + BigInt((match[2] ?? '').padEnd(decimals, '0') || '0');
}

/**
 * Texto digitado em pt-BR ("1.234,56", "7.125" = sete mil cento e vinte e cinco) → mesmos campos em decimal canônico,
 * como o Form Request faz no servidor (BrazilianNumber::parse), e então calcula.
 */
export function calculateTyped(input) {
    const fix = (value) => (value === null || value === undefined ? value : normalize(value));

    return calculate({ ...input, cost: fix(input.cost), freight: fix(input.freight), taxPct: fix(input.taxPct), marginPct: fix(input.marginPct), referencePrice: fix(input.referencePrice), quantity: fix(input.quantity) });
}

/**
 * @param {{cost: string, freight: string, taxPct: string, marginPct: string, referencePrice?: string|null, quantity: string}} input decimais canônicos
 * Lança PricingError (Error com `code` 'invalid_input' | 'price_out_of_range' e `field`).
 */
export function calculate(input) {
    const cost = canonical(input.cost, 2) ?? (() => { throw invalid('cost'); })();
    const freight = canonical(input.freight, 2) ?? (() => { throw invalid('freight'); })();
    const tax = canonical(input.taxPct, 2) ?? (() => { throw invalid('tax_pct'); })();
    const margin = canonical(input.marginPct, 2) ?? (() => { throw invalid('margin_pct'); })();
    const quantity = canonical(input.quantity, 3) ?? (() => { throw invalid('quantity'); })();
    const hasReference = input.referencePrice !== null && input.referencePrice !== undefined && String(input.referencePrice).trim() !== '';
    const reference = hasReference ? (canonical(input.referencePrice, 2) ?? (() => { throw invalid('reference_price'); })()) : null;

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

    // Mesmos limites do servidor (PriceCalculator): custo, frete e referência ≤ 99.999.999,99; quantidade ≤ 9.999.999.999,999.
    if (cost > MAX_INPUT_CENTS || freight > MAX_INPUT_CENTS || (reference !== null && reference > MAX_INPUT_CENTS) || quantity > MAX_QUANTITY_MILLI) {
        throw new PricingError('price_out_of_range');
    }

    // A01: o frete é TOTAL. F = frete × 1000 (escala dos milésimos da quantidade q).
    const f = freight * 1000n;
    const final = ceilDiv((cost * quantity + f) * BASIS, quantity * divisor);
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
        const perUnit = reference - taxAtReference - cost;
        const num = perUnit * quantity - f;
        // Mesmos limites de 64 bits do servidor: perUnit×q e num×10000 (até a metade do inteiro).
        if (abs(perUnit * quantity) > MAX_INT64 || abs(num * BASIS) > MAX_INT64 / 2n) {
            throw new PricingError('price_out_of_range');
        }
        netMargin = roundDiv(num, quantity);
        netBp = roundDiv(num * BASIS, reference * quantity);
        netTotal = roundDiv(num, 1000n);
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
        marginAtFinalCents: roundDiv((final - taxAtFinal - cost) * quantity - f, quantity),
        finalTotalCents: approximate(roundDiv(final * quantity, 1000n)),
        taxAtReferenceCents: taxAtReference,
        netMarginCents: netMargin,
        netMarginBp: netBp,
        netMarginTotalCents: netTotal,
        verdict,
    };
}

// Totais acima de 2^53 − 1 ficam aproximados ao double mais próximo (como o float do servidor); a tela mostra "—".
export const approximate = (value) => (value > MAX_EXACT_TOTAL ? BigInt(Number(value)) : value);

// Valor unitário (centavos) × quantidade (milésimos) = total na quantidade, meio-para-cima (espelho de PriceCalculator::totalOf).
// Acima de 2^53 − 1 a tela mostra "—" (igual ao servidor).
export const totalOf = (cents, quantityMilli) => roundDiv(cents * quantityMilli, 1000n);
// Composição exibida do total (espelho de PriceCalculator::displayComposition): a margem é o resto, para as partes fecharem com o total.
export const displayComposition = (r) => {
    const cost = totalOf(r.costCents, r.quantityMilli);
    const tax = totalOf(r.taxAtFinalCents, r.quantityMilli);
    const total = r.finalTotalCents;
    if ([cost, tax, total].some((value) => value > MAX_EXACT_TOTAL)) {
        return null;
    }
    return { cost, freight: r.freightCents, tax, margin: total - cost - r.freightCents - tax, total };
};
export const shownMoney = (cents) => (cents > MAX_EXACT_TOTAL ? '—' : formatMoney(cents));

const LABELS = { worth_it: 'Compensa', not_worth_it: 'Não compensa' };

/**
 * Mesmo exemplo numérico de App\Support\Pricing\PriceExplanation::steps() (as 3 etapas do bloco "Como o cálculo é feito").
 * `labels` traz os rótulos traduzidos do veredito (padrão: pt-BR).
 */
export function explain(result, showMargins, labels = LABELS) {
    const step1 = `(${formatMoney(result.costCents)} × ${formatMilli(result.quantityMilli)} + ${formatMoney(result.freightCents)}) ÷ (${formatMilli(result.quantityMilli)} × (100% − ${formatTyped(result.taxBp)} − ${formatTyped(result.marginBp)})) = ${formatMoney(result.finalCents)}`;

    if (result.verdict === null) {
        return { step1, step2: null, step3: null };
    }

    // Tudo em totais na quantidade: referência × quantidade − (custo × quantidade + frete total) − tributo × quantidade = margem líquida total.
    const q = result.quantityMilli;
    const step2 = showMargins
        ? `${shownMoney(totalOf(result.referenceCents, q))} − ${shownMoney(totalOf(result.costCents, q) + result.freightCents)} − ${shownMoney(totalOf(result.taxAtReferenceCents, q))} = ${shownMoney(result.netMarginTotalCents)} · ${formatPercent(result.netMarginBp)}`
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

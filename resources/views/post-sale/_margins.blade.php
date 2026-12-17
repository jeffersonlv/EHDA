{{-- Passo 4 (só com "Margens"): margens bruta, calculada e tributada por item, diferença real × estimada e consolidado do edital, com "N de M itens". --}}
@php
    use App\Support\Money;
    $fmt = fn (?int $cents) => $cents === null ? '—' : Money::format($cents);
    $pct = fn (?int $bp) => $bp === null ? '—' : Money::formatPercent($bp);
    $c = $consolidated;
    $pp = fn (int $bp) => str_replace(['%', '-'], [' p.p.', '−'], Money::formatPercent($bp));
    $signed = fn (int $cents) => str_replace('-', '−', Money::format($cents));
@endphp
<section class="card" id="margins" data-collapsible x-data="collapsible('margins')" :data-collapsed="isCollapsed()" x-on:post-sale-reveal.window="reveal($event)">
    <div class="card-header">
        <div>
            <h2 class="section-title">{{ __('post_sale.margin.step_title') }}</h2>
            <p class="text-sm text-ink-muted">{{ __('post_sale.margin.step_hint') }}</p>
        </div>
        <x-collapse-toggle />
    </div>
    @if ($c->grossCount === 0)
        <div class="card-body"><p class="text-sm text-ink-muted">{{ __('post_sale.margin.none') }}</p></div>
    @else
        <table class="rtable">
            <thead>
                <tr>
                    <th scope="col">{{ __('post_sale.margin.item') }}</th>
                    <th scope="col">{{ __('post_sale.margin.sale') }}</th>
                    <th scope="col">{{ __('post_sale.margin.cost') }}</th>
                    <th scope="col">{{ __('post_sale.margin.gross') }}</th>
                    <th scope="col">{{ __('post_sale.margin.tax') }}</th>
                    <th scope="col">{{ __('post_sale.margin.tax_actual') }}</th>
                    <th scope="col">{{ __('post_sale.margin.calculated') }}</th>
                    <th scope="col">{{ __('post_sale.margin.taxed') }}</th>
                    <th scope="col">{{ __('post_sale.margin.delta') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lines as [$note, $line])
                    @php $item = $tender->items->firstWhere('id', $line->tender_item_id); $m = $margins[$line->getKey()] ?? null; @endphp
                    <tr>
                        <td data-label="{{ __('post_sale.margin.item') }}" class="font-medium">{{ $item->number }}. {{ $canSeeProducts ? $item->product->name : __('tenders.hidden.product') }}</td>
                        <td data-label="{{ __('post_sale.margin.sale') }}" class="tabular-nums sm:whitespace-nowrap">{{ $line->formattedSale() }}</td>
                        <td data-label="{{ __('post_sale.margin.cost') }}" class="tabular-nums sm:whitespace-nowrap">{{ $fmt($m?->costCents) }}</td>
                        <td data-label="{{ __('post_sale.margin.gross') }}" class="tabular-nums">{{ $m === null ? '—' : $fmt($m->grossMarginCents).' · '.$pct($m->grossMarginBp) }}</td>
                        <td data-label="{{ __('post_sale.margin.tax') }}" class="tabular-nums">{{ $m?->estimatedTaxCents === null ? '—' : $fmt($m->estimatedTaxCents).' · '.Money::formatPercent((int) $m->estimatedTaxBp) }}</td>
                        <td data-label="{{ __('post_sale.margin.tax_actual') }}" class="tabular-nums">{{ $m?->actualTaxCents === null ? '—' : $fmt($m->actualTaxCents).' · '.Money::formatPercent((int) $m->actualTaxBp) }}</td>
                        <td data-label="{{ __('post_sale.margin.calculated') }}" class="tabular-nums">{{ $m?->calculatedMarginCents === null ? '—' : $fmt($m->calculatedMarginCents).' · '.$pct($m->calculatedMarginBp) }}</td>
                        <td data-label="{{ __('post_sale.margin.taxed') }}" class="tabular-nums">{{ $m?->taxedMarginCents === null ? '—' : $fmt($m->taxedMarginCents).' · '.$pct($m->taxedMarginBp) }}</td>
                        <td data-label="{{ __('post_sale.margin.delta') }}" class="tabular-nums">{{ $m?->deltaCents === null ? '—' : $signed($m->deltaCents).' · '.$pp((int) $m->deltaBp) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" class="px-4 py-3 text-left text-sm font-semibold max-sm:hidden">{{ __('post_sale.margin.consolidated') }}</th>
                    <td data-label="{{ __('post_sale.margin.consolidated') }}" class="tabular-nums sm:whitespace-nowrap px-4 py-3 text-sm font-semibold">{{ $fmt($c->grossSaleCents) }}<span class="block text-xs font-normal text-ink-muted">{{ __('post_sale.margin.count', ['count' => $c->grossCount, 'total' => $c->totalItems]) }}</span></td>
                    <td data-label="{{ __('post_sale.margin.cost') }}" class="tabular-nums sm:whitespace-nowrap px-4 py-3 text-sm font-semibold">{{ $fmt($c->grossCostCents) }}</td>
                    <td data-label="{{ __('post_sale.margin.gross') }}" class="tabular-nums px-4 py-3 text-sm font-semibold">{{ $fmt($c->grossMarginCents) }} · {{ $pct($c->grossMarginBp) }}<span class="block text-xs font-normal text-ink-muted">{{ __('post_sale.margin.count', ['count' => $c->grossCount, 'total' => $c->totalItems]) }}</span></td>
                    <td data-label="{{ __('post_sale.margin.tax') }}" class="tabular-nums px-4 py-3 text-sm font-semibold">{{ $fmt($c->estimatedTaxCents) }}@if ($c->effectiveEstimatedTaxBp !== null)<span class="block text-xs font-normal text-ink-muted">{{ __('post_sale.margin.effective_tax', ['value' => $pct($c->effectiveEstimatedTaxBp)]) }}</span>@endif</td>
                    <td data-label="{{ __('post_sale.margin.tax_actual') }}" class="tabular-nums px-4 py-3 text-sm font-semibold">{{ $fmt($c->actualTaxCents) }}@if ($c->effectiveActualTaxBp !== null)<span class="block text-xs font-normal text-ink-muted">{{ __('post_sale.margin.effective_actual_tax', ['value' => $pct($c->effectiveActualTaxBp)]) }}</span>@endif</td>
                    <td data-label="{{ __('post_sale.margin.calculated') }}" class="tabular-nums px-4 py-3 text-sm font-semibold">{{ $fmt($c->calculatedMarginCents) }} · {{ $pct($c->calculatedMarginBp) }}<span class="block text-xs font-normal text-ink-muted">{{ __('post_sale.margin.count', ['count' => $c->calculatedCount, 'total' => $c->totalItems]) }}</span></td>
                    <td data-label="{{ __('post_sale.margin.taxed') }}" class="tabular-nums px-4 py-3 text-sm font-semibold">{{ $fmt($c->taxedMarginCents) }} · {{ $pct($c->taxedMarginBp) }}<span class="block text-xs font-normal text-ink-muted">{{ __('post_sale.margin.count', ['count' => $c->taxedCount, 'total' => $c->totalItems]) }}</span></td>
                    <td data-label="{{ __('post_sale.margin.delta') }}" class="tabular-nums px-4 py-3 text-sm font-semibold">{{ $c->deltaCents === null ? '—' : $signed($c->deltaCents).' · '.$pp((int) $c->deltaBp) }}<span class="block text-xs font-normal text-ink-muted">{{ __('post_sale.margin.count', ['count' => $c->deltaCount, 'total' => $c->totalItems]) }}</span></td>
                </tr>
            </tfoot>
        </table>
        @if ($c->deltaCents !== null)
            <div class="card-body border-t border-line-soft text-sm" id="margin-delta">
                {{ $c->effectiveActualTaxBp !== null && $c->effectiveEstimatedTaxBp !== null
                    ? __('post_sale.margin.delta_sentence', ['delta' => $signed($c->deltaCents), 'pp' => $pp((int) $c->deltaBp), 'actual' => $pct($c->effectiveActualTaxBp), 'estimated' => $pct($c->effectiveEstimatedTaxBp)])
                    : __('post_sale.margin.delta_sentence_plain', ['delta' => $signed($c->deltaCents), 'pp' => $pp((int) $c->deltaBp)]) }}
            </div>
        @endif
        <div class="card-body border-t border-line-soft text-sm text-ink-muted">{{ __('post_sale.margin.incomplete') }}</div>
    @endif
</section>

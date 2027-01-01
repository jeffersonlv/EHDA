@php
    use App\Models\PriceSimulation;
    use App\Support\Money;
    use App\Support\Pricing\PriceCalculator;
    use App\Support\Pricing\PriceExplanation;
    $editing = $simulation !== null;
    $margins = $see->margins;
    $quote = $draft->quote;
    $item = $draft->item;
    $r = $result;
    $i = $r?->input;
    $dash = __('app.common.none');
    // Total acima de 2^53 é aproximado (float): a tela mostra "—", como o JS.
    $money = fn (int|float|null $cents) => $cents === null || is_float($cents) ? $dash : Money::format($cents);
    // Composição e referência em totais na quantidade (frete sempre total).
    $totalOf = fn (?int $cents) => $r === null || $cents === null ? null : PriceCalculator::totalOf($cents, $i->quantityMilli);
    $composition = $r === null ? null : PriceCalculator::displayComposition($r);
    $pct = fn (?int $bp) => $bp === null ? $dash : Money::formatPercent($bp);
    $steps = $r !== null ? PriceExplanation::steps($r, $margins) : ['step1' => '', 'step2' => null, 'step3' => null];
    $unit = trim((string) ($quote?->unit ?? $item?->unit ?? ''));
    $verdict = $r?->verdict;
    $verdictText = $verdict === null
        ? __('price_simulations.verdict_none_text')
        : __($verdict->toBool() ? 'price_simulations.verdict_worth_text' : 'price_simulations.verdict_not_worth_text', ['margin' => $pct($i->marginBp)]);
    $texts = collect(['worth_it', 'not_worth_it', 'no_verdict', 'verdict_worth_text', 'verdict_not_worth_text', 'verdict_none_text', 'total_for', 'out_of_range', 'js_invalid', 'js_too_many', 'how_reference_needed'])
        ->mapWithKeys(fn ($key) => [$key => __('price_simulations.'.$key)])->put('sum', __('price_simulations.validation.sum'))->all();
    $totalLabel = __('price_simulations.total_for', ['quantity' => $r ? Money::formatMilli($i->quantityMilli) : '', 'unit' => $unit]);
    $field = fn (string $name) => is_string($old = old($name, $values[$name] ?? '')) ? $old : ($values[$name] ?? '');
    $originLine = null;
    if ($item && $see->tenders) {
        $originLine = collect([$item->tender->number, __('price_simulations.item_n', ['number' => $item->number]), $item->relationLoaded('product') ? $item->product?->name : null])->filter()->implode(' · ');
    }
    if ($quote && $see->quotes) {
        $originLine = collect([$quote->code(), $quote->relationLoaded('supplier') ? $quote->supplier->name : null, $originLine])->filter()->implode(' · ');
    }
@endphp
<x-layouts.app :title="__('price_simulations.title')">
    <x-page-header help="calculator" :title="$editing ? $simulation->label($see) : __('price_simulations.title')" :subtitle="__('price_simulations.subtitle')">
        <x-slot:actions>
            @if ($editing)
                <a href="{{ route('price-simulations.index') }}" class="btn btn-secondary">{{ __('price_simulations.new_simulation') }}</a>
            @endif
            <a href="{{ route('price-simulations.saved') }}" class="btn btn-secondary">{{ __('price_simulations.saved_title') }}</a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->any())
        <div class="alert alert-err" role="alert">
            <div>
                <p class="font-semibold">{{ __('price_simulations.errors_title') }}</p>
                <ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            </div>
        </div>
    @endif
    @foreach ($draft->notices as $notice)
        <p class="alert alert-warn" role="status">{{ $notice }}</p>
    @endforeach

    @if ($quotes->isNotEmpty())
        <section class="card filter-panel" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle class="filter-toggle-inset" />
            <form method="GET" action="{{ route('price-simulations.index') }}" class="card-body flex flex-wrap items-end gap-3" x-data="autoSubmit" x-on:change="submit">
                <div class="min-w-0 flex-1 basis-72">
                    <label for="quote-select" class="field-label">{{ __('price_simulations.from_quote') }}</label>
                    <select x-picker id="quote-select" name="quote" class="input">
                        <option value="">{{ __('price_simulations.from_quote_none') }}</option>
                        @foreach ($quotes as $q)
                            <option value="{{ $q->uuid }}" @selected($selectedQuote === $q->uuid)>{{ $q->code() }} · {{ $q->supplier->name }} · {{ $q->product->name }} · {{ Money::format(Money::toCents((string) $q->price)) }}</option>
                        @endforeach
                    </select>
                    <p class="field-hint">{{ __('price_simulations.from_quote_help') }}</p>
                </div>
                <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('price_simulations.from_quote_load') }}</button>
            </form>
        </section>
    @endif

    <form id="calculator-form" method="POST" action="{{ $editing ? route('price-simulations.update', $simulation) : route('price-simulations.store') }}" novalidate
          x-data="priceCalculator" data-show-margins="{{ $margins ? '1' : '0' }}" data-unit="{{ $unit }}" data-texts="{{ json_encode($texts, JSON_UNESCAPED_UNICODE) }}"
          class="grid min-w-0 grid-cols-1 gap-5 lg:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif
        @if ($see->quotes && $quote)<input type="hidden" name="quote" value="{{ $quote->uuid }}">@endif
        @if ($see->tenders && $item)<input type="hidden" name="tender_item" value="{{ $item->uuid }}">@endif

        <section class="card" aria-labelledby="inputs-title">
            <div class="card-header"><h2 id="inputs-title" class="section-title">{{ __('price_simulations.inputs') }}</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1">
                @if ($originLine)
                    <p class="text-sm sm:col-span-2 lg:col-span-1"><span class="field-label">{{ __('price_simulations.origin_label') }}</span><span class="mt-1 block text-ink-soft">{{ $originLine }}</span></p>
                @endif
                <x-form.input name="title" :label="__('price_simulations.title_field')" :value="$field('title')" maxlength="120" :hint="__('price_simulations.title_help')" class="sm:col-span-2 lg:col-span-1" />
                <x-form.input name="cost" :label="__('price_simulations.cost')" :value="$field('cost')" inputmode="decimal" autocomplete="off" required x-on:input="recalc" />
                <x-form.input name="freight" :label="__('price_simulations.freight')" :value="$field('freight')" inputmode="decimal" autocomplete="off" required x-on:input="recalc" :hint="$draft->freightHint ?? __('price_simulations.freight_help')" />
                <x-form.input name="tax_pct" :label="__('price_simulations.tax_pct').' (%)'" :value="$field('tax_pct')" inputmode="decimal" autocomplete="off" required x-on:input="recalc" :hint="$draft->taxFromQuote ? __('price_simulations.tax_from_quote_hint') : null" />
                <x-form.input name="margin_pct" :label="__('price_simulations.margin_pct').' (%)'" :value="$field('margin_pct')" inputmode="decimal" autocomplete="off" required x-on:input="recalc" :hint="__('price_simulations.tax_margin_hint')" />
                <p class="field-error sm:col-span-2 lg:col-span-1" role="alert" x-bind:hidden="noError" x-text="error" @if (! $errors->any()) hidden @endif></p>
                <x-form.input name="reference_price" :label="__('price_simulations.reference_price')" :value="$field('reference_price')" inputmode="decimal" autocomplete="off" x-on:input="recalc" :hint="__('price_simulations.reference_price_help')" class="sm:col-span-2 lg:col-span-1" />
                <x-form.input name="quantity" :label="__('price_simulations.quantity')" :value="$field('quantity')" inputmode="decimal" data-decimals="3" autocomplete="off" required x-on:input="recalc" />
            </div>
        </section>

        <div class="flex min-w-0 flex-col gap-5">
            <section class="card" aria-labelledby="result-title" aria-live="polite">
                <div class="card-header">
                    <h2 id="result-title" class="section-title">{{ __('price_simulations.result') }}</h2>
                    <span x-ref="verdictBadge" class="badge {{ $verdict?->badgeClass() ?? 'badge-neutral' }}" x-text="verdictLabel">{{ $verdict?->label() ?? __('price_simulations.no_verdict') }}</span>
                </div>
                <div class="card-body flex flex-col gap-5">
                    <div>
                        <p class="field-label">{{ __('price_simulations.final_price_unit') }}</p>
                        <p class="mt-1 font-display text-4xl font-semibold tabular-nums text-brand-link" x-text="finalText">{{ $money($r?->finalCents) }}</p>
                        <p class="field-hint">{{ __('price_simulations.final_price_help') }}</p>
                        <p class="mt-2 text-sm text-ink-soft"><span x-text="totalLabel">{{ trim($totalLabel) }}</span>: <strong class="tabular-nums text-ink" x-text="totalText">{{ $money($r?->finalTotalCents) }}</strong></p>
                    </div>

                    <div class="flex flex-col gap-3">
                        <p class="field-label">{{ __('price_simulations.composition') }}</p>
                        <x-pricing.composition-bar :result="$r" />
                        <dl class="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                            <div class="flex items-center justify-between gap-3"><dt class="text-ink-soft"><span class="mr-2 inline-block h-2.5 w-2.5 rounded-full bg-brand-link" aria-hidden="true"></span>{{ __('price_simulations.cost_short') }}</dt><dd class="font-medium tabular-nums" x-text="costLegend">{{ $r ? $money($composition['cost'] ?? null) : '' }}</dd></div>
                            <div class="flex items-center justify-between gap-3"><dt class="text-ink-soft"><span class="mr-2 inline-block h-2.5 w-2.5 rounded-full bg-brand-500" aria-hidden="true"></span>{{ __('price_simulations.freight_short') }}</dt><dd class="font-medium tabular-nums" x-text="freightLegend">{{ $r ? $money($composition['freight'] ?? null) : '' }}</dd></div>
                            <div class="flex items-center justify-between gap-3"><dt class="text-ink-soft"><span class="mr-2 inline-block h-2.5 w-2.5 rounded-full bg-warning-border" aria-hidden="true"></span>{{ __('price_simulations.tax_short') }}</dt><dd class="font-medium tabular-nums" x-text="taxLegend">{{ $r ? $money($composition['tax'] ?? null).' · '.$pct($i->taxBp) : '' }}</dd></div>
                            <div class="flex items-center justify-between gap-3"><dt class="text-ink-soft"><span class="mr-2 inline-block h-2.5 w-2.5 rounded-full bg-success-border" aria-hidden="true"></span>{{ __('price_simulations.margin_short') }}</dt><dd class="font-medium tabular-nums" x-text="marginLegend">{{ $r ? ($margins ? $money($composition['margin'] ?? null).' · ' : '').$pct($i->marginBp) : '' }}</dd></div>
                        </dl>
                    </div>

                    <div class="rounded-lg border border-line bg-surface-alt p-4">
                        <p class="field-label">{{ __('price_simulations.at_reference') }}</p>
                        <dl class="mt-2 flex flex-col gap-1.5 text-sm">
                            <div class="flex justify-between gap-3"><dt class="text-ink-soft">{{ __('price_simulations.reference_value') }}</dt><dd class="font-medium tabular-nums" x-text="referenceText">{{ $money($totalOf($i?->referenceCents)) }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-ink-soft">{{ __('price_simulations.minus_cost_freight') }}</dt><dd class="font-medium tabular-nums" x-text="costFreightText">{{ $i?->referenceCents === null ? $dash : $money($totalOf($i->costCents) + $i->freightCents) }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-ink-soft">{{ __('price_simulations.minus_tax') }}</dt><dd class="font-medium tabular-nums" x-text="taxReferenceText">{{ $money($totalOf($r?->taxAtReferenceCents)) }}</dd></div>
                            @if ($margins)
                                <div class="flex justify-between gap-3 border-t border-line pt-1.5"><dt class="font-semibold">{{ __('price_simulations.net_margin_total') }}</dt><dd class="font-semibold tabular-nums"><span x-text="netTotalText">{{ $money($r?->netMarginTotalCents) }}</span> · <span x-text="netPercentText">{{ $pct($r?->netMarginBp) }}</span></dd></div>
                            @endif
                        </dl>
                        <p class="mt-3 text-sm font-medium text-ink-soft" x-text="verdictText">{{ $verdictText }}</p>
                    </div>
                </div>
            </section>

            <x-form-actions>
                @if ($editing)
                    @can('update', $simulation)
                        <button type="submit" class="btn btn-primary" x-bind:disabled="blocked">{{ __('price_simulations.save_changes') }}</button>
                    @endcan
                    @can('create', PriceSimulation::class)
                        {{-- REV4-05: a origem vem da simulação aberta (servidor), não dos campos ocultos, que dependem do que o usuário vê. --}}
                        <button type="submit" name="_method" value="POST" formaction="{{ route('price-simulations.store', ['from' => $simulation->uuid]) }}" class="btn btn-secondary" x-bind:disabled="blocked">{{ __('price_simulations.save_as_new') }}</button>
                    @endcan
                    @can('delete', $simulation)
                        <button type="submit" form="delete-simulation" class="btn btn-secondary text-danger-fg">{{ __('price_simulations.delete') }}</button>
                    @endcan
                @else
                    @can('create', PriceSimulation::class)
                        <button type="submit" class="btn btn-primary" x-bind:disabled="blocked">{{ __('price_simulations.save') }}</button>
                    @endcan
                @endif
                <noscript><button type="submit" name="_method" value="POST" formaction="{{ route('price-simulations.preview') }}" class="btn btn-secondary">{{ __('price_simulations.calculate') }}</button></noscript>
                <a href="{{ route('price-simulations.index') }}" class="btn btn-secondary">{{ __('price_simulations.clear') }}</a>
            </x-form-actions>
        </div>

        <section class="card lg:col-span-2" aria-labelledby="how-title">
            <div class="card-header">
                <div>
                    <h2 id="how-title" class="section-title">{{ __('price_simulations.how_title') }}</h2>
                    <p class="text-sm text-ink-muted">{{ __('price_simulations.how_subtitle') }}</p>
                </div>
            </div>
            <ol class="card-body grid grid-cols-1 gap-5 text-sm lg:grid-cols-3">
                <li class="min-w-0">
                    <h3 class="font-semibold">{{ __('price_simulations.how_final_title') }}</h3>
                    <p class="mt-1 text-ink-soft">{{ __('price_simulations.how_final_formula') }}</p>
                    <p class="mt-1 text-ink-soft">{{ __('price_simulations.how_rounding') }}</p>
                    <p class="mt-2"><span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('price_simulations.how_example') }}</span><br><span class="tabular-nums" x-text="step1Text">{{ $steps['step1'] }}</span></p>
                </li>
                <li class="min-w-0">
                    <h3 class="font-semibold">{{ __($margins ? 'price_simulations.how_margin_title' : 'price_simulations.how_margin_title_hidden') }}</h3>
                    @if ($margins)
                        <p class="mt-1 text-ink-soft">{{ __('price_simulations.how_step2_formula') }}</p>
                        <p class="mt-2"><span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('price_simulations.how_example') }}</span><br><span class="tabular-nums" x-text="step2Text">{{ $steps['step2'] ?? __('price_simulations.how_reference_needed') }}</span></p>
                    @else
                        <p class="mt-1 text-ink-soft">{{ __('price_simulations.how_step2_hidden') }}</p>
                    @endif
                </li>
                <li class="min-w-0">
                    <h3 class="font-semibold">{{ __('price_simulations.verdict') }}</h3>
                    <p class="mt-1 text-ink-soft">{{ __($margins ? 'price_simulations.how_step3_rule' : 'price_simulations.how_step3_rule_hidden') }}</p>
                    <p class="mt-2 tabular-nums" x-text="step3Text">{{ $steps['step3'] ?? __('price_simulations.how_reference_needed') }}</p>
                </li>
            </ol>
        </section>
    </form>

    @if ($editing)
        @can('delete', $simulation)
            <x-confirm-form id="delete-simulation" :action="route('price-simulations.destroy', $simulation)" method="DELETE" :confirm="__('price_simulations.confirm_delete', ['title' => $simulation->label($see)])" />
        @endcan
    @endif

    <section class="card" aria-labelledby="saved-title">
        <div class="card-header">
            <div>
                <h2 id="saved-title" class="section-title">{{ __('price_simulations.saved_title') }}</h2>
                <p class="text-sm text-ink-muted">{{ __('price_simulations.saved_subtitle') }}</p>
            </div>
            <a href="{{ route('price-simulations.saved') }}" class="btn btn-secondary max-sm:w-full">{{ __('price_simulations.view_all') }} ({{ $savedTotal }})</a>
        </div>
        @if ($recent->isEmpty())
            <x-empty-state :title="__('price_simulations.empty')" :text="__('price_simulations.empty_text')" icon="calculator" />
        @else
            @include('calculator._table', ['simulations' => $recent])
        @endif
    </section>
</x-layouts.app>

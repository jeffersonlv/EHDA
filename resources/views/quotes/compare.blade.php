@php
    use App\Enums\Module;
    use App\Models\Quote;
    use App\Models\TenderItem;
    use App\Support\Money;
    $quantityLabel = $quantity === null ? null : TenderItem::formatQuantity($quantity);
    $canSimulate = $see->canSimulate();
    $createParams = array_filter(['product' => $product?->uuid, 'tender_item' => $item?->uuid]);
    $exportParams = array_filter(['product' => $product?->uuid, 'tender_item' => $item?->uuid, 'period' => $period === 'all' ? null : $period, 'quantity' => $quantityInput === null ? null : Money::inputTrim($quantityInput)]); // canônico → pt-BR: o link é lido de novo pelo parser (R1b)
@endphp
<x-layouts.app :title="__('quotes.compare.title')">
    <nav aria-label="{{ __('quotes.title') }}" class="-mb-3 text-sm text-ink-muted">
        <a href="{{ route('quotes.index') }}" class="link link-touch">{{ __('quotes.title') }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ __('quotes.compare.crumb') }}</span>
    </nav>

    <x-page-header help="quotes_compare" :title="__('quotes.compare.title')">
        <x-slot:actions>
            @if ($product)
                @canModule(Module::Quotes, 'export')
                    <a href="{{ route('quotes.compare.export', $exportParams) }}" class="btn btn-secondary">{{ __('app.actions.export') }}</a>
                @endcanModule
                @can('create', Quote::class)
                    <a href="{{ route('quotes.create', $createParams) }}" class="btn btn-primary">{{ __('quotes.compare.request_other') }}</a>
                @endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($products->isEmpty())
        <section class="card">
            <x-empty-state :title="__('quotes.compare.empty_title')" :text="__('quotes.compare.empty_text')" icon="quotes">
                @can('create', Quote::class)
                    <a href="{{ route('quotes.create') }}" class="btn btn-primary mt-2">{{ __('quotes.new') }}</a>
                @endcan
            </x-empty-state>
        </section>
    @else
        <section class="card">
            <form method="GET" action="{{ route('quotes.compare') }}" class="filter-bar" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
                <div class="filter-grow">
                    <label for="product" class="field-label">{{ __('quotes.fields.product') }}</label>
                    <select x-picker id="product" name="product" class="input">
                        @foreach ($products as $option)
                            <option value="{{ $option->uuid }}" @selected($product?->id === $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($see->tenders && $product)
                    <div class="filter-grow">
                        <label for="tender_item" class="field-label">{{ __('quotes.compare.context') }}</label>
                        <select x-picker id="tender_item" name="tender_item" class="input">
                            <option value="">{{ __('quotes.compare.no_tender') }}</option>
                            @foreach ($itemOptions as $option)
                                <option value="{{ $option->uuid }}" @selected($item?->id === $option->id)>{{ __('quotes.tender_item_option', ['tender' => $option->tender->number, 'item' => $option->number, 'quantity' => $option->formattedQuantity(), 'unit' => $option->unit]) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                @if (! $item)
                    <div class="filter-field sm:w-40">
                        <label for="quantity" class="field-label">{{ __('quotes.compare.quantity') }}</label>
                        <input id="quantity" name="quantity" type="text" inputmode="decimal" data-decimals="3" autocomplete="off" class="input" value="{{ Money::inputTrim($quantityInput) }}" placeholder="{{ $quantityLabel ?? '' }}">
                    </div>
                @endif
                <div class="filter-field sm:w-48">
                    <label for="period" class="field-label">{{ __('quotes.compare.period') }}</label>
                    <select x-picker id="period" name="period" class="input">
                        @foreach (['30', '60', 'all'] as $key)
                            <option value="{{ $key }}" @selected($period === $key)>{{ __('quotes.compare.periods.'.$key) }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('quotes.compare.update') }}</button>
            </form>

            @if ($product === null)
                <x-empty-state :title="__('quotes.compare.no_product')" icon="quotes" />
            @elseif ($result['total'] === 0)
                <x-empty-state :title="__('quotes.compare.no_rows')" :text="$quoteCount > 0 ? __('quotes.compare.no_rows_period') : null" icon="quotes" />
            @endif
        </section>

        @if ($product !== null && $result['total'] > 0)
            <div class="flex min-w-0 flex-col gap-5">
                <div class="order-first grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-3 lg:order-last">
                    <section class="card card-body flex flex-col gap-1">
                        <h2 class="field-label">{{ __('quotes.compare.best_cost') }}</h2>
                        @if ($result['best_cost'])
                            @php $best = $result['best_cost']; @endphp
                            <p class="text-xl font-semibold tabular-nums">{{ Money::format($best['total']) }}</p>
                            <p class="text-sm text-ink-soft [overflow-wrap:anywhere]">{{ $best['rows'][0]->supplier->name }}</p>
                            @if (count($best['rows']) > 1)
                                <p class="text-xs text-ink-muted">{{ trans_choice('quotes.compare.ties', count($best['rows']) - 1, ['count' => count($best['rows']) - 1]) }}</p>
                            @endif
                        @else
                            <p class="text-xl font-semibold">{{ __('app.common.none') }}</p>
                            <p class="text-sm text-ink-soft">{{ $result['answered'] === 0 ? __('quotes.compare.no_answers') : __('quotes.compare.no_cost') }}</p>
                        @endif
                    </section>
                    <section class="card card-body flex flex-col gap-1">
                        <h2 class="field-label">{{ __('quotes.compare.best_lead') }}</h2>
                        @if ($result['best_lead'])
                            @php $lead = $result['best_lead']; @endphp
                            <p class="text-xl font-semibold tabular-nums">{{ trans_choice('quotes.days', $lead['days'], ['count' => $lead['days']]) }}</p>
                            <p class="text-sm text-ink-soft [overflow-wrap:anywhere]">{{ $lead['rows'][0]->supplier->name }} · {{ Money::format(Money::toCents((string) $lead['rows'][0]->price)) }}{{ __('quotes.compare.per_unit_short') }}</p>
                            @if (count($lead['rows']) > 1)
                                <p class="text-xs text-ink-muted">{{ trans_choice('quotes.compare.ties', count($lead['rows']) - 1, ['count' => count($lead['rows']) - 1]) }}</p>
                            @endif
                        @else
                            <p class="text-xl font-semibold">{{ __('app.common.none') }}</p>
                            <p class="text-sm text-ink-soft">{{ __('quotes.compare.no_answers') }}</p>
                        @endif
                    </section>
                    <section class="card card-body flex flex-col gap-1">
                        <h2 class="field-label">{{ __('quotes.compare.answers') }}</h2>
                        <p class="text-xl font-semibold tabular-nums">{{ __('quotes.compare.answers_of', ['answered' => $result['answered'], 'total' => $result['total']]) }}</p>
                        @if ($result['waiting'] > 0)
                            <p class="text-sm text-ink-soft">{{ trans_choice('quotes.compare.waiting_since', (int) $result['oldest_waiting_days'], ['days' => $result['oldest_waiting_days']]) }}</p>
                        @endif
                    </section>
                </div>

                <section class="card">
                    <table class="rtable rtable-wide">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('quotes.columns.supplier') }}</th>
                                <th scope="col">{{ __('quotes.columns.status') }}</th>
                                <th scope="col">{{ __('quotes.columns.price') }}</th>
                                <th scope="col">{{ __('quotes.columns.freight') }}</th>
                                <th scope="col">{{ __('quotes.compare.tax') }}</th>
                                <th scope="col">{{ __('quotes.columns.lead_time') }}</th>
                                <th scope="col">{{ $quantityLabel ? __('quotes.compare.total_q', ['quantity' => $quantityLabel, 'unit' => $unit]) : __('quotes.compare.total') }}</th>
                                <th scope="col">{{ __('quotes.compare.attachment') }}</th>
                                <th scope="col"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($result['rows'] as $row)
                                @php $q = $row['quote']; @endphp
                                <tr @class(['row-pending' => ! $q->isAnswered()])>
                                    <td data-label="{{ __('quotes.columns.supplier') }}" class="cell-main">
                                        <span class="flex min-w-0 flex-col">
                                            <a href="{{ route('quotes.show', $q) }}" class="link link-touch font-medium">{{ $q->supplier->name }}</a>
                                            <span class="text-xs text-ink-muted">{{ $q->code() }} · {{ $q->isAnswered() ? __('quotes.compare.answered_on', ['date' => $q->answered_at->format('d/m')]) : __('quotes.compare.requested_on', ['date' => $q->requested_at->format('d/m')]) }}</span>
                                        </span>
                                    </td>
                                    <td data-label="{{ __('quotes.columns.status') }}"><x-quotes.status-badge :quote="$q" /></td>
                                    <td data-label="{{ __('quotes.columns.price') }}">
                                        <span class="flex flex-wrap items-center gap-2"><x-quotes.money :value="$q->price" />@if ($row['lowest_price'])<x-quotes.lowest-badge />@endif</span>
                                    </td>
                                    <td data-label="{{ __('quotes.columns.freight') }}"><x-quotes.freight :quote="$q" /></td>
                                    <td data-label="{{ __('quotes.compare.tax') }}" class="whitespace-nowrap tabular-nums">{{ $q->tax_pct === null ? __('app.common.none') : str_replace('.', ',', rtrim(rtrim((string) $q->tax_pct, '0'), '.')).'%' }}</td>
                                    <td data-label="{{ __('quotes.columns.lead_time') }}">
                                        <span class="flex flex-wrap items-center gap-2"><span class="whitespace-nowrap tabular-nums">{{ $q->lead_time_days === null ? __('app.common.none') : trans_choice('quotes.days', $q->lead_time_days, ['count' => $q->lead_time_days]) }}</span>@if ($row['lowest_lead'])<x-quotes.lowest-badge />@endif</span>
                                    </td>
                                    <td data-label="{{ $quantityLabel ? __('quotes.compare.total_q', ['quantity' => $quantityLabel, 'unit' => $unit]) : __('quotes.compare.total') }}">
                                        <span class="flex min-w-0 flex-col items-start gap-1">
                                            <span class="flex flex-wrap items-center gap-2">
                                                <span class="whitespace-nowrap font-semibold tabular-nums">{{ $row['total'] === null ? __('app.common.none') : Money::format($row['total']) }}</span>
                                                @if ($row['lowest_cost'])<x-quotes.lowest-badge />@endif
                                            </span>
                                            @if ($q->isAnswered() && $row['freight_missing'])
                                                <span class="text-xs text-ink-muted">{{ __('quotes.compare.freight_missing') }}</span>
                                            @endif
                                            @if ($row['other_quantity'])
                                                <span class="text-xs text-ink-muted">{{ __('quotes.compare.other_quantity', ['quantity' => TenderItem::formatQuantity((string) $q->reference_quantity), 'unit' => $q->unit]) }}</span>
                                            @endif
                                        </span>
                                    </td>
                                    <td data-label="{{ __('quotes.compare.attachment') }}">
                                        @if ($q->hasAttachment())
                                            <a href="{{ route('quotes.attachment', $q) }}" class="link link-touch">{{ __('quotes.compare.pdf') }}<span class="sr-only"> {{ $q->code() }}</span></a>
                                        @else
                                            {{ __('app.common.none') }}
                                        @endif
                                    </td>
                                    <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                        <x-row-actions>
                                            @if ($q->isAnswered())
                                                @if ($canSimulate)
                                                    <a href="{{ route('price-simulations.index', ['quote' => $q->uuid]) }}" class="btn btn-secondary">{{ __('quotes.simulate') }}<span class="sr-only"> {{ $q->code() }}</span></a>
                                                @endif
                                            @else
                                                @can('update', $q)
                                                    <a href="{{ route('quotes.show', $q) }}" class="btn btn-secondary">{{ __('quotes.register_answer') }}<span class="sr-only"> {{ $q->code() }}</span></a>
                                                @endcan
                                            @endif
                                        </x-row-actions>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="border-t border-line px-4 py-3 text-sm text-ink-muted sm:px-5">{{ __('quotes.compare.note') }}</p>
                </section>
            </div>
        @endif
    @endif
</x-layouts.app>

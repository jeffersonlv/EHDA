@php
    use App\Enums\Module;
    use App\Models\Quote;
    $tab = $filters['tab'] ?? 'all';
    $period = $filters['period'] ?? '30';
    $tabUrl = fn (string $key) => route('quotes.index', array_filter(array_merge($filters, ['tab' => $key === 'all' ? null : $key]), fn ($v) => $v !== null));
    $canSimulate = $see->canSimulate();
@endphp
<x-layouts.app :title="__('quotes.title')">
    <x-page-header help="quotes" :title="__('quotes.title')">
        <x-slot:actions>
            <a href="{{ route('quotes.compare') }}" class="btn btn-secondary">{{ __('quotes.compare_by_product') }}</a>
            @canModule(Module::Quotes, 'export')
                <a href="{{ route('quotes.export', $filters) }}" class="btn btn-secondary">{{ __('app.actions.export') }}</a>
            @endcanModule
            @can('create', Quote::class)
                <a href="{{ route('quotes.create') }}" class="btn btn-primary">{{ __('quotes.new') }}</a>
            @endcan
        </x-slot:actions>
    </x-page-header>


    <section class="card">
        <form method="GET" action="{{ route('quotes.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __('quotes.search_placeholder') }}">
            </div>
            <div class="filter-field">
                <label for="tab" class="field-label">{{ __('quotes.filters.status') }}</label>
                <select x-picker id="tab" name="tab" class="input">
                    @foreach (Quote::TABS as $key)
                        <option value="{{ $key === 'all' ? '' : $key }}" @selected($tab === $key)>{{ $key === 'all' ? __('quotes.filters.all_status') : __('quotes.tabs.'.$key) }} ({{ $counts[$key] }})</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="product" class="field-label">{{ __('quotes.filters.product') }}</label>
                <select x-picker id="product" name="product" class="input">
                    <option value="">{{ __('quotes.filters.all_products') }}</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->uuid }}" @selected(($filters['product'] ?? null) === $product->uuid)>{{ $product->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="supplier" class="field-label">{{ __('quotes.filters.supplier') }}</label>
                <select x-picker id="supplier" name="supplier" class="input">
                    <option value="">{{ __('quotes.filters.all_suppliers') }}</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->uuid }}" @selected(($filters['supplier'] ?? null) === $supplier->uuid)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </div>
            @if ($see->tenders)
                <div class="filter-field">
                    <label for="tender" class="field-label">{{ __('quotes.filters.tender') }}</label>
                    <select x-picker id="tender" name="tender" class="input">
                        <option value="">{{ __('quotes.filters.all_tenders') }}</option>
                        @foreach ($tenders as $tender)
                            <option value="{{ $tender->uuid }}" @selected(($filters['tender'] ?? null) === $tender->uuid)>{{ $tender->number }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="filter-field">
                <label for="period" class="field-label">{{ __('quotes.filters.requested') }}</label>
                <select x-picker id="period" name="period" class="input">
                    @foreach (Quote::PERIODS as $key)
                        <option value="{{ $key === '30' ? '' : $key }}" @selected($period === $key)>{{ __('quotes.periods.'.$key) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field sm:w-40">
                <label for="from" class="field-label">{{ __('quotes.filters.from') }}</label>
                <input id="from" name="from" type="date" data-filter-group="date" value="{{ $filters['from'] ?? '' }}" min="2000-01-01" max="2099-12-31" class="input" @error('from') aria-invalid="true" @enderror>
                <x-input-error name="from" />
            </div>
            <div class="filter-field sm:w-40">
                <label for="to" class="field-label">{{ __('quotes.filters.to') }}</label>
                <input id="to" name="to" type="date" data-filter-group="date" value="{{ $filters['to'] ?? '' }}" min="2000-01-01" max="2099-12-31" class="input" @error('to') aria-invalid="true" @enderror>
                <x-input-error name="to" />
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ route('quotes.index') }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        @if ($quotes->isEmpty())
            @if ($filters !== [])
                <x-empty-state :title="__('quotes.empty_search')" icon="quotes" />
            @else
                <x-empty-state :title="__('quotes.empty_title')" :text="__('quotes.empty_text')" icon="quotes">
                    @can('create', Quote::class)
                        <a href="{{ route('quotes.create') }}" class="btn btn-primary mt-2">{{ __('quotes.new') }}</a>
                    @endcan
                </x-empty-state>
            @endif
        @else
            <form id="quotes-selection" method="get" action="{{ route('quotes.export') }}" class="contents" x-data="selectionCounter">
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-3 sm:px-5">
                @canModule(Module::Quotes, 'export')
                    <button type="submit" class="btn btn-secondary" x-bind:disabled="count === 0" data-selection-export>
                        {{ __('quotes.selection.export') }} <span class="tabular-nums" x-text="count"></span>
                    </button>
                @endcanModule
                <div class="flex items-center gap-2 max-lg:hidden" x-data="densityToggle">
                    <button type="button" class="btn btn-secondary" x-on:click="toggle" x-bind:aria-pressed="compact" aria-pressed="false">{{ __('app.ux.density_compact') }}</button>
                </div>
            </div>
            <table class="rtable rtable-wide rtable-tight" data-list x-data="sortableTable">
                <thead>
                    <tr>
                        <th scope="col" class="w-10"><span class="sr-only">{{ __('quotes.selection.select') }}</span></th>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('quotes.columns.product') }}</button></th>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('quotes.columns.supplier') }}</button></th>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('quotes.columns.requested') }}</button></th>
                        <th scope="col">{{ __('quotes.columns.status') }}</th>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('quotes.columns.price') }}</button></th>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('quotes.columns.lead_time') }}</button></th>
                        <th scope="col">{{ __('quotes.columns.freight') }}</th>
                        <th scope="col">{{ __('quotes.columns.answered') }}</th>
                        <th scope="col"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($quotes as $quote)
                        @php $waiting = $quote->waitingDays($company); @endphp
                        <tr @class(['row-pending' => ! $quote->isAnswered(), 'rtable-row-grouped'])>
                            <td data-label="{{ __('quotes.selection.select') }}" class="w-10"><input type="checkbox" name="ids[]" value="{{ $quote->uuid }}" class="h-5 w-5" aria-label="{{ $quote->code() }}" x-on:change="update"></td>
                            <td data-label="{{ __('quotes.columns.product') }}" class="cell-main">
                                <span class="flex min-w-0 flex-col">
                                    <a href="{{ route('quotes.show', $quote) }}" class="link link-touch font-medium">{{ $quote->product->name }}</a>
                                    <span class="text-xs text-ink-muted">{{ $quote->code() }}@if ($see->tenders && $quote->tenderItem) · {{ __('quotes.tender_item', ['tender' => $quote->tenderItem->tender->number, 'item' => $quote->tenderItem->number]) }}@endif</span>
                                </span>
                            </td>
                            <td data-label="{{ __('quotes.columns.supplier') }}">
                                <span class="flex min-w-0 flex-col">
                                    <span class="font-medium">{{ $quote->supplier->name }}</span>
                                    @if ($see->suppliers && $quote->contact)
                                        <span class="text-xs text-ink-muted">{{ $quote->contact->name }}</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="{{ __('quotes.columns.requested') }}" data-sort-value="{{ $quote->requested_at->format('Y-m-d') }}" class="whitespace-nowrap tabular-nums">{{ $quote->requested_at->format(__('app.formats.date')) }}</td>
                            <td data-label="{{ __('quotes.columns.status') }}">
                                <span class="flex min-w-0 flex-col items-start gap-1">
                                    <x-quotes.status-badge :quote="$quote" />
                                    @if ($waiting !== null)
                                        <span class="text-xs text-ink-muted">{{ $waiting === 0 ? __('quotes.since_today') : trans_choice('quotes.waiting_days', $waiting, ['count' => $waiting]) }}</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="{{ __('quotes.columns.price') }}" data-sort-value="{{ $quote->price ?? '' }}" class="cell-group"><x-quotes.money :value="$quote->price" /></td>
                            <td data-label="{{ __('quotes.columns.lead_time') }}" data-sort-value="{{ $quote->lead_time_days ?? '' }}" class="cell-group whitespace-nowrap tabular-nums">{{ $quote->lead_time_days === null ? __('app.common.none') : trans_choice('quotes.days', $quote->lead_time_days, ['count' => $quote->lead_time_days]) }}</td>
                            <td data-label="{{ __('quotes.columns.freight') }}" class="cell-group"><x-quotes.freight :quote="$quote" /></td>
                            <td data-label="{{ __('quotes.columns.answered') }}">
                                @if ($quote->answered_at)
                                    <span class="flex min-w-0 flex-col">
                                        <span class="whitespace-nowrap tabular-nums">{{ $quote->answered_at->format(__('app.formats.date')) }}</span>
                                        <span class="text-xs text-ink-muted">{{ trans_choice('quotes.response_in', $quote->response_days, ['count' => $quote->response_days]) }}</span>
                                    </span>
                                @else
                                    {{ __('app.common.none') }}
                                @endif
                            </td>
                            <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                <x-row-actions>
                                    @if (! $quote->isAnswered())
                                        @can('update', $quote)
                                            <a href="{{ route('quotes.show', $quote) }}" class="btn btn-secondary">{{ __('quotes.register_answer') }}<span class="sr-only"> {{ $quote->code() }}</span></a>
                                        @endcan
                                    @else
                                        <a href="{{ route('quotes.compare', ['product' => $quote->product->uuid]) }}" class="btn btn-secondary">{{ __('quotes.compare.action') }}<span class="sr-only"> {{ $quote->code() }}</span></a>
                                        @if ($canSimulate)
                                            <a href="{{ route('price-simulations.index', ['quote' => $quote->uuid]) }}" class="btn btn-secondary">{{ __('quotes.simulate') }}<span class="sr-only"> {{ $quote->code() }}</span></a>
                                        @endif
                                    @endif
                                </x-row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </form>
        @endif

        <x-list-footer :paginator="$quotes" :label="__('quotes.showing', ['shown' => $quotes->total(), 'total' => $overall])" />
    </section>
</x-layouts.app>

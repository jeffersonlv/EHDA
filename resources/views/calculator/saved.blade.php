@php
    use App\Models\PriceSimulation;
    $period = $filters['period'] ?? 'all';
@endphp
<x-layouts.app :title="__('price_simulations.saved_title')">
    <x-page-header help="calculator_saved" :title="__('price_simulations.saved_title')" :subtitle="__('price_simulations.saved_subtitle')">
        <x-slot:actions>
            <a href="{{ route('price-simulations.index') }}" class="btn btn-secondary">{{ __('price_simulations.back_to_tool') }}</a>
            @can('export', PriceSimulation::class)
                <a href="{{ route('price-simulations.export', $filters) }}" class="btn btn-secondary">{{ __('price_simulations.export_csv') }}</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <section class="card">
        <form method="GET" action="{{ route('price-simulations.saved') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __($see->quotes ? 'price_simulations.filters.search_placeholder' : 'price_simulations.filters.search_placeholder_basic') }}">
            </div>
            <div class="filter-field">
                <label for="verdict" class="field-label">{{ __('price_simulations.filters.verdict') }}</label>
                <select x-picker id="verdict" name="verdict" class="input">
                    <option value="">{{ __('price_simulations.filters.all_verdicts') }}</option>
                    @foreach (PriceSimulation::VERDICTS as $key)
                        <option value="{{ $key }}" @selected(($filters['verdict'] ?? null) === $key)>{{ $key === 'no_reference' ? __('price_simulations.no_verdict') : __('price_simulations.'.$key) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="origin" class="field-label">{{ __('price_simulations.filters.origin') }}</label>
                <select x-picker id="origin" name="origin" class="input">
                    <option value="">{{ __('price_simulations.filters.all_origins') }}</option>
                    @foreach (PriceSimulation::ORIGINS as $key)
                        <option value="{{ $key }}" @selected(($filters['origin'] ?? null) === $key)>{{ __('price_simulations.origins.'.$key) }}</option>
                    @endforeach
                </select>
            </div>
            @if ($see->tenders)
                <div class="filter-field">
                    <label for="tender" class="field-label">{{ __('price_simulations.filters.tender') }}</label>
                    <select x-picker id="tender" name="tender" class="input">
                        <option value="">{{ __('price_simulations.filters.all_tenders') }}</option>
                        @foreach ($tenders as $tender)
                            <option value="{{ $tender->uuid }}" @selected(($filters['tender'] ?? null) === $tender->uuid)>{{ $tender->number }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="filter-field">
                <label for="period" class="field-label">{{ __('price_simulations.filters.period') }}</label>
                <select x-picker id="period" name="period" class="input">
                    @foreach (PriceSimulation::PERIODS as $key)
                        <option value="{{ $key === 'all' ? '' : $key }}" @selected($period === $key)>{{ __('price_simulations.periods.'.$key) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field sm:w-40">
                <label for="from" class="field-label">{{ __('price_simulations.filters.from') }}</label>
                <input id="from" name="from" type="date" data-filter-group="date" value="{{ $filters['from'] ?? '' }}" min="2000-01-01" max="2099-12-31" class="input" @error('from') aria-invalid="true" @enderror>
                <x-input-error name="from" />
            </div>
            <div class="filter-field sm:w-40">
                <label for="to" class="field-label">{{ __('price_simulations.filters.to') }}</label>
                <input id="to" name="to" type="date" data-filter-group="date" value="{{ $filters['to'] ?? '' }}" min="2000-01-01" max="2099-12-31" class="input" @error('to') aria-invalid="true" @enderror>
                <x-input-error name="to" />
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ route('price-simulations.saved') }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        @if ($simulations->isEmpty())
            @if ($filters !== [])
                <x-empty-state :title="__('price_simulations.empty_search')" icon="calculator" />
            @else
                <x-empty-state :title="__('price_simulations.empty')" :text="__('price_simulations.empty_text')" icon="calculator" />
            @endif
        @else
            @include('calculator._table', ['simulations' => $simulations])
        @endif

        <x-list-footer :paginator="$simulations" :label="__('price_simulations.showing', ['shown' => $simulations->total(), 'total' => $overall])" />
    </section>
</x-layouts.app>

{{-- Análises de faturamento (ADR-0022). $analytics vem de BillingAnalytics; cada bloco só existe com o "Ver" da sua fonte. --}}
@props(['analytics', 'from', 'to', 'currentMonth'])
@php
    $presets = collect([3, 6, 12])->map(fn (int $n) => [
        'n' => $n,
        'de' => \Carbon\CarbonImmutable::createFromFormat('Y-m', $currentMonth)->subMonths($n - 1)->format('Y-m'),
        'ate' => $currentMonth,
    ]);
@endphp
@if ($analytics['any'])
<section class="mt-8" aria-labelledby="analytics-title" data-analytics>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 id="analytics-title" class="section-title">{{ __('dashboard.analytics.title') }}</h2>
            <p class="text-sm text-ink-muted">{{ __('dashboard.analytics.subtitle') }}</p>
        </div>
        <form method="GET" action="{{ route('dashboard') }}" class="filter-panel flex flex-wrap items-end gap-3" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="flex flex-col gap-1">
                <label for="de" class="text-sm font-medium text-ink-soft">{{ __('dashboard.analytics.from') }}</label>
                <input id="de" name="de" type="month" value="{{ $from }}" min="2000-01" max="2099-12" class="input" data-filter-group="period" data-filter-default="{{ $defaultFrom }}">
            </div>
            <div class="flex flex-col gap-1">
                <label for="ate" class="text-sm font-medium text-ink-soft">{{ __('dashboard.analytics.to') }}</label>
                <input id="ate" name="ate" type="month" value="{{ $to }}" min="2000-01" max="2099-12" class="input" data-filter-group="period" data-filter-default="{{ $defaultTo }}">
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
        </form>
    </div>

    <nav aria-label="{{ __('dashboard.analytics.presets') }}" class="mb-4 flex flex-wrap gap-2">
        @foreach ($presets as $preset)
            <a href="{{ route('dashboard', ['de' => $preset['de'], 'ate' => $preset['ate']]) }}"
                class="link-touch inline-flex min-h-touch items-center rounded-full border border-line px-4 text-sm font-medium text-ink-soft hover:border-brand-600 hover:text-brand-link {{ $from === $preset['de'] && $to === $preset['ate'] ? 'border-brand-600 bg-brand-50 text-brand-link' : '' }}"
                @if ($from === $preset['de'] && $to === $preset['ate']) aria-current="true" @endif>
                {{ __('dashboard.analytics.last_months', ['count' => $preset['n']]) }}
            </a>
        @endforeach
    </nav>

    @if ($analytics['kpis'] !== [])
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($analytics['kpis'] as $kpi)
                <section class="card flex flex-col" aria-labelledby="kpi-{{ $kpi['key'] }}" data-kpi="{{ $kpi['key'] }}">
                    <div class="flex flex-1 flex-col gap-1 p-4 sm:p-5">
                        <div class="flex items-start justify-between gap-2">
                            <h3 id="kpi-{{ $kpi['key'] }}" class="text-sm font-semibold text-ink-soft">{{ $kpi['label'] }}</h3>
                            <x-dashboard.info :text="$kpi['origin']" :label="__('dashboard.analytics.info_label', ['name' => $kpi['label']])" />
                        </div>
                        <p class="font-display text-3xl font-bold leading-none tabular-nums text-ink" data-value>{{ $kpi['value'] }}</p>
                        <p class="text-sm text-ink-muted">{{ $kpi['caption'] }}</p>
                    </div>
                </section>
            @endforeach
        </div>
    @endif

    @if ($analytics['showChart'])
        <section class="card mt-4" aria-labelledby="chart-title" data-chart="billed">
            <div class="card-header">
                <h3 id="chart-title" class="text-sm font-semibold text-ink-soft">{{ __('dashboard.analytics.chart.title') }}</h3>
                <x-dashboard.info :text="__('dashboard.analytics.origin.chart')" :label="__('dashboard.analytics.info_label', ['name' => __('dashboard.analytics.chart.title')])" />
            </div>
            <div class="card-body">
                @if ($analytics['months'] === [] || $analytics['chartMax'] === 0)
                    <p class="py-10 text-center text-sm text-ink-muted">{{ __('dashboard.analytics.chart.empty') }}</p>
                @else
                    <svg viewBox="0 0 600 200" class="h-auto w-full" role="img" aria-labelledby="chart-title chart-desc">
                        <title id="chart-title">{{ __('dashboard.analytics.chart.title') }}</title>
                        <desc id="chart-desc">{{ __('dashboard.analytics.chart.desc') }}</desc>
                        <line x1="0" x2="600" y1="170" y2="170" class="stroke-line" stroke-width="1"></line>
                        @foreach ($analytics['months'] as $bar)
                            <g>
                                <title>{{ $bar['label'] }}: {{ $bar['value'] }}</title>
                                <rect x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['w'] }}" height="{{ max($bar['h'], 1) }}" rx="4" class="fill-brand-link"></rect>
                                <text x="{{ $bar['x'] + $bar['w'] / 2 }}" y="170" dy="18" text-anchor="middle" class="fill-ink-muted text-[12px]">{{ $bar['label'] }}</text>
                            </g>
                        @endforeach
                    </svg>
                @endif
            </div>
        </section>
    @endif

    @if ($analytics['showOrgs'] || $analytics['showSuppliers'])
        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            @if ($analytics['showOrgs'])
                <section class="card" aria-labelledby="orgs-title" data-rank="orgs">
                    <div class="card-header">
                        <h3 id="orgs-title" class="text-sm font-semibold text-ink-soft">{{ __('dashboard.analytics.orgs.title') }}</h3>
                        <x-dashboard.info :text="__('dashboard.analytics.origin.orgs')" :label="__('dashboard.analytics.info_label', ['name' => __('dashboard.analytics.orgs.title')])" />
                    </div>
                    <div class="card-body">
                        @if ($analytics['orgs'] === [])
                            <p class="py-6 text-center text-sm text-ink-muted">{{ __('dashboard.analytics.orgs.empty') }}</p>
                        @else
                            <ol class="flex flex-col gap-4">
                                @foreach ($analytics['orgs'] as $org)
                                    <li class="flex flex-col gap-1">
                                        <div class="flex items-baseline justify-between gap-3">
                                            <span class="min-w-0 truncate text-sm font-medium text-ink">{{ $org['name'] }}</span>
                                            <span class="shrink-0 text-sm tabular-nums text-ink-muted"><strong class="text-ink">{{ $org['count'] }}</strong> {{ trans_choice('dashboard.analytics.orgs.editais', $org['count']) }}</span>
                                        </div>
                                        <progress class="h-2 w-full accent-brand-600" max="100" value="{{ $org['share'] }}" aria-label="{{ __('dashboard.analytics.orgs.share', ['share' => $org['share']]) }}"></progress>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                </section>
            @endif

            @if ($analytics['showSuppliers'])
                <section class="card" aria-labelledby="suppliers-title" data-rank="suppliers">
                    <div class="card-header">
                        <h3 id="suppliers-title" class="text-sm font-semibold text-ink-soft">{{ __('dashboard.analytics.suppliers.title') }}</h3>
                        <x-dashboard.info :text="__($analytics['supplierValue'] ? 'dashboard.analytics.origin.suppliers_value' : 'dashboard.analytics.origin.suppliers_count')" :label="__('dashboard.analytics.info_label', ['name' => __('dashboard.analytics.suppliers.title')])" />
                    </div>
                    <div class="card-body">
                        @if ($analytics['suppliers'] === [])
                            <p class="py-6 text-center text-sm text-ink-muted">{{ __('dashboard.analytics.suppliers.empty') }}</p>
                        @else
                            <ol class="flex flex-col gap-4">
                                @foreach ($analytics['suppliers'] as $supplier)
                                    <li class="flex flex-col gap-1">
                                        <div class="flex items-baseline justify-between gap-3">
                                            <span class="min-w-0 truncate text-sm font-medium text-ink">{{ $supplier['name'] }}</span>
                                            @if ($analytics['supplierValue'])
                                                <span class="shrink-0 text-sm tabular-nums text-ink"><strong>{{ $supplier['value'] }}</strong> <span class="text-ink-muted">· {{ $supplier['share'] }}%</span></span>
                                            @else
                                                <span class="shrink-0 text-sm tabular-nums text-ink-muted"><strong class="text-ink">{{ $supplier['count'] }}</strong> {{ trans_choice('dashboard.analytics.suppliers.purchases', $supplier['count']) }}</span>
                                            @endif
                                        </div>
                                        <progress class="h-2 w-full accent-brand-600" max="100" value="{{ $supplier['share'] }}" aria-label="{{ __('dashboard.analytics.suppliers.share', ['share' => $supplier['share']]) }}"></progress>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    @endif

    <aside class="mt-4 rounded-lg border border-line-soft bg-canvas p-4 text-sm text-ink-soft" aria-labelledby="sources-title">
        <h3 id="sources-title" class="font-semibold text-ink">{{ __('dashboard.analytics.sources.title') }}</h3>
        <p class="mt-1">{{ __('dashboard.analytics.sources.text') }}</p>
        @if (! $analytics['supplierValue'] && $analytics['showSuppliers'])
            <p class="mt-2">{{ __('dashboard.analytics.sources.hidden') }}</p>
        @endif
    </aside>
</section>
@endif

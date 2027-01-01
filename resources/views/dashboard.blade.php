<x-layouts.app :title="__('app.dashboard.title')">
    <x-page-header help="dashboard" :title="__('app.dashboard.title')" :subtitle="$today" />

    @if ($cards !== [])
        <form method="GET" action="{{ route('dashboard') }}" class="filter-panel mb-4 flex flex-wrap items-end gap-3" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="flex flex-col gap-1">
                <label for="mes" class="text-sm font-medium text-ink-soft">{{ __('dashboard.month_filter') }}</label>
                <input id="mes" name="mes" type="month" value="{{ $month }}" min="2000-01" max="2099-12" class="input" data-filter-default="{{ $currentMonth }}">
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($month !== $currentMonth)
                <a href="{{ route('dashboard') }}" class="link link-touch text-sm">{{ __('dashboard.month_current') }}</a>
            @endif
        </form>
    @endif

    @if ($cards === [])
        {{-- Sem "Ver" em nenhum módulo de origem não há cartão (nem número): o estado vazio do M0. --}}
        <section class="card flex flex-col items-center gap-3 px-4 py-12 text-center sm:px-6">
            <span class="grid h-12 w-12 place-items-center rounded-full bg-brand-50 text-brand-link" aria-hidden="true">
                <x-icon name="inbox" :size="22" />
            </span>
            <h2 class="section-title">{{ __('app.dashboard.empty_title') }}</h2>
            <p class="max-w-prose text-sm text-ink-muted">{{ __('app.dashboard.empty_text') }}</p>
        </section>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($cards as $card)
                <x-dashboard.stat-card :card="$card" />
            @endforeach
        </div>

        <x-dashboard.alert-list :alerts="$alerts" />

        <x-dashboard.billing-analytics :analytics="$analytics" :from="$from" :to="$to" :default-from="$defaultFrom" :default-to="$defaultTo" :current-month="$currentMonth" />
    @endif
</x-layouts.app>

<x-layouts.app :title="__('widgets.title')">
    <x-page-header :title="__('widgets.title')" :subtitle="__('widgets.subtitle', ['range' => $period->rangeLabel()])" />

    {{-- Filtro global de período (ADR-0031). Recolhível em qualquer largura, com o botão "Filtros" e a contagem. --}}
    <form method="GET" action="{{ route('widgets.index') }}" class="filter-panel mb-4 flex flex-wrap items-end gap-3" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
        <x-filter-toggle />
        <div class="flex min-w-0 flex-1 flex-col gap-1 sm:max-w-xs">
            <label for="periodo" class="text-sm font-medium text-ink-soft">{{ __('widgets.period.label') }}</label>
            <select id="periodo" name="periodo" class="input" x-picker data-filter-default="{{ \App\Services\Dashboard\Widgets\DashboardPeriod::DEFAULT }}">
                @foreach ($periodOptions as $value => $label)
                    <option value="{{ $value }}" @selected($period->key === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex flex-col gap-1">
            <label for="de" class="text-sm font-medium text-ink-soft">{{ __('widgets.period.from') }}</label>
            <input id="de" name="de" type="date" class="input" value="{{ $period->key === 'personalizado' ? $period->from->format('Y-m-d') : '' }}">
        </div>
        <div class="flex flex-col gap-1">
            <label for="ate" class="text-sm font-medium text-ink-soft">{{ __('widgets.period.to') }}</label>
            <input id="ate" name="ate" type="date" class="input" value="{{ $period->key === 'personalizado' ? $period->to->format('Y-m-d') : '' }}">
        </div>
        <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('widgets.period.apply') }}</button>
    </form>

    {{-- Ações do layout: adicionar, modelos, histórico. Cada uma abre como painel próprio (sem JavaScript). --}}
    <div class="mb-4 flex flex-wrap gap-2">
        <details class="w-full sm:w-auto">
            <summary class="btn btn-primary cursor-pointer list-none">{{ __('widgets.toolbar.add') }}</summary>
            <div class="card mt-3 flex flex-col gap-2 p-4">
                <p class="text-sm text-ink-muted">{{ __('widgets.toolbar.add_help') }}</p>
                @forelse ($library as $item)
                    <form method="POST" action="{{ route('widgets.store') }}" class="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2">
                        @csrf
                        <input type="hidden" name="widget" value="{{ $item['key'] }}">
                        <span class="text-sm font-medium">{{ $item['title'] }}</span>
                        <button type="submit" class="btn btn-secondary min-h-touch">{{ __('widgets.toolbar.add') }}</button>
                    </form>
                @empty
                    <p class="text-sm text-ink-muted">{{ __('widgets.toolbar.add_none') }}</p>
                @endforelse
            </div>
        </details>

        <details class="w-full sm:w-auto">
            <summary class="btn btn-secondary cursor-pointer list-none">{{ __('widgets.toolbar.templates') }}</summary>
            <div class="card mt-3 flex flex-col gap-2 p-4">
                <p class="text-sm text-ink-muted">{{ __('widgets.toolbar.templates_help') }}</p>
                @foreach ($templates as $key => $template)
                    <form method="POST" action="{{ route('widgets.template') }}" class="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2">
                        @csrf
                        <input type="hidden" name="template" value="{{ $key }}">
                        <span class="text-sm font-medium">{{ $template['title'] }}</span>
                        <button type="submit" class="btn btn-secondary min-h-touch">{{ __('widgets.toolbar.template_apply') }}</button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('widgets.reset') }}">
                    @csrf
                    <button type="submit" class="link link-touch text-sm">{{ __('widgets.toolbar.reset') }}</button>
                </form>
            </div>
        </details>

        <details class="w-full sm:w-auto">
            <summary class="btn btn-secondary cursor-pointer list-none">{{ __('widgets.toolbar.history') }}</summary>
            <div class="card mt-3 flex flex-col gap-2 p-4">
                <p class="text-sm text-ink-muted">{{ __('widgets.toolbar.history_help') }}</p>
                @forelse ($versions as $version)
                    <form method="POST" action="{{ route('widgets.restore', $version) }}" class="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2">
                        @csrf
                        <span class="text-sm">{{ $version->created_at->format('d/m/Y H:i') }} · {{ $version->reason }}</span>
                        <button type="submit" class="btn btn-secondary min-h-touch">{{ __('widgets.toolbar.history_restore') }}</button>
                    </form>
                @empty
                    <p class="text-sm text-ink-muted">{{ __('widgets.toolbar.history_empty') }}</p>
                @endforelse
            </div>
        </details>
    </div>

    @if ($widgets === [])
        <section class="card flex flex-col items-center gap-3 px-4 py-12 text-center sm:px-6">
            <h2 class="section-title">{{ __('widgets.toolbar.add_none') }}</h2>
            <p class="max-w-prose text-sm text-ink-muted">{{ __('widgets.toolbar.add_help') }}</p>
        </section>
    @else
        {{-- Grade: 1 coluna no celular, 2 no tablet, 12 colunas no desktop. A largura (4, 6 ou 12) vira col-span. --}}
        <div id="widget-board" class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-12" x-data="widgetBoard" data-reorder-url="{{ route('widgets.reorder') }}" data-refresh-url="{{ route('widgets.index', $periodQuery) }}">
            @foreach ($widgets as $widget)
                @include('dashboard-custom.widget', ['widget' => $widget, 'periodQuery' => $periodQuery])
            @endforeach
        </div>
        <p class="mt-3 text-xs text-ink-muted">{{ __('widgets.card.auto_refresh') }}</p>
    @endif

    @if ($hiddenWidgets !== [])
        <section class="mt-6">
            <h2 class="section-title mb-1">{{ __('widgets.toolbar.hidden') }}</h2>
            <p class="mb-3 text-sm text-ink-muted">{{ __('widgets.toolbar.hidden_help') }}</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($hiddenWidgets as $item)
                    <form method="POST" action="{{ route('widgets.update', $item['key']) }}" class="flex items-center gap-2 rounded-lg border border-line px-3 py-2">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="hidden" value="0">
                        <span class="text-sm">{{ $item['title'] }}</span>
                        <button type="submit" class="btn btn-secondary min-h-touch">{{ __('widgets.toolbar.show') }}</button>
                    </form>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.app>

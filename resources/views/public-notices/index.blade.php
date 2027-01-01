<x-layouts.app :title="__('public_notices.nav.title')">
    <x-page-header :title="__('public_notices.nav.title')" :subtitle="__('public_notices.index.subtitle')" />

    <p class="mb-4">
        <a href="{{ route('public-notices.favorites') }}" class="btn btn-secondary">{{ __('public_notices.favorites.link') }}</a>
    </p>

    @if ($stale)
        <p class="alert alert-warn" role="status">
            {{ $lastUpdate ? __('public_notices.index.stale', ['date' => $lastUpdate->setTimezone($tz)->format('d/m/Y H:i')]) : __('public_notices.index.never') }}
        </p>
    @endif

    <form method="get" action="{{ route('public-notices.index') }}" class="card card-body form-grid filter-panel" aria-labelledby="pn-filter-title" x-data="filterBar" :data-collapsed="isCollapsed()">
        <x-filter-toggle />
        <h2 id="pn-filter-title" class="section-title span-full">{{ __('public_notices.index.filters') }}</h2>

        <div class="span-full flex flex-col gap-1.5">
            <label for="pn-q">{{ __('public_notices.index.words') }}</label>
            <input class="input" id="pn-q" name="q" type="search" maxlength="200" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('public_notices.index.words_hint') }}">
        </div>

        <fieldset class="span-full min-w-0">
            <legend class="text-base">{{ __('public_notices.index.modality') }}</legend>
            <div class="mt-1.5 grid grid-cols-1 gap-x-5 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($modalities as $code)
                    <label class="inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                        <input type="checkbox" name="modality[]" value="{{ $code }}" class="checkbox" @checked(in_array($code, array_map('intval', $filters['modality'] ?? []), true))>
                        {{ __('public_notices.modalities.'.$code) }}
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="flex flex-col gap-1.5">
            <label for="pn-uf">{{ __('public_notices.index.uf') }}</label>
            <input class="input" id="pn-uf" name="uf[]" type="text" maxlength="2" value="{{ implode(' ', $filters['uf'] ?? []) }}" placeholder="SP RJ">
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="pn-min">{{ __('public_notices.index.min_value') }}</label>
            <input class="input" id="pn-min" name="min_value" data-filter-group="value" type="number" min="0" step="0.01" value="{{ $filters['min_value'] ?? '' }}">
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="pn-max">{{ __('public_notices.index.max_value') }}</label>
            <input class="input" id="pn-max" name="max_value" data-filter-group="value" type="number" min="0" step="0.01" value="{{ $filters['max_value'] ?? '' }}">
        </div>

        <label class="span-full inline-flex items-center gap-2">
            <input type="checkbox" name="include_unknown" value="1" @checked(! empty($filters['include_unknown']))>
            {{ __('public_notices.index.include_unknown') }}
        </label>

        <fieldset class="span-full min-w-0">
            <legend class="text-base">{{ __('public_notices.index.origin') }}</legend>
            <div class="mt-1.5 flex flex-wrap gap-x-5 gap-y-1">
                <label class="inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                    <input type="checkbox" name="origin[]" value="pncp" class="checkbox" @checked(in_array('pncp', $filters['origin'] ?? [], true))>
                    {{ __('public_notices.index.origin_pncp') }}
                </label>
                <label class="inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                    <input type="checkbox" name="origin[]" value="ehda" class="checkbox" @checked(in_array('ehda', $filters['origin'] ?? [], true))>
                    {{ __('public_notices.index.origin_ehda') }}
                </label>
            </div>
        </fieldset>

        <div class="flex flex-col gap-1.5">
            <label for="pn-from">{{ __('public_notices.index.closes_from') }}</label>
            <input class="input" id="pn-from" name="closes_from" type="date" data-filter-group="closes" value="{{ $filters['closes_from'] ?? '' }}">
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="pn-to">{{ __('public_notices.index.closes_to') }}</label>
            <input class="input" id="pn-to" name="closes_to" type="date" data-filter-group="closes" value="{{ $filters['closes_to'] ?? '' }}">
        </div>

        <div class="span-full flex gap-3">
            <button type="submit" class="btn btn-primary">{{ __('public_notices.index.apply') }}</button>
            <a href="{{ route('public-notices.index') }}" class="btn btn-secondary">{{ __('public_notices.index.clear') }}</a>
        </div>
    </form>

    <p class="text-sm mt-4">
        {{ __('public_notices.index.updated_at', ['date' => $lastUpdate ? $lastUpdate->setTimezone($tz)->format('d/m/Y H:i') : '—']) }}
    </p>

    <section aria-labelledby="pn-results-title" class="mt-4">
        <h2 id="pn-results-title" class="section-title">{{ __('public_notices.index.results', ['count' => $notices->total()]) }}</h2>

        @forelse ($notices as $notice)
            @php($item = $matched[$notice->id] ?? null)
            <article class="card card-body mb-3 relative pr-16">
                @if ($notice->source_system)
                    <p class="mb-2"><span class="badge badge-brand">{{ __('public_notices.index.source_system') }} {{ $notice->source_system }}</span></p>
                @else
                    <p class="mb-2"><span class="badge badge-neutral">{{ __('public_notices.index.source_unknown') }}</span></p>
                @endif
                <p class="text-sm">{{ $notice->org_name }} · {{ $notice->uf }}{{ $notice->municipality ? ' · '.$notice->municipality : '' }}</p>
                <h3 class="font-semibold mt-1">
                    <a href="{{ route('public-notices.show', ['notice' => $notice->uuid] + request()->query()) }}">{{ \Illuminate\Support\Str::limit($notice->object, 220) }}</a>
                </h3>
                @include('public-notices._favorite-heart', ['uuid' => $notice->uuid, 'favorite' => in_array($notice->uuid, $favorites, true)])
                <p class="text-sm mt-1">
                    {{ $notice->modality_name }} · {{ __('public_notices.index.closes_at') }}
                    {{ $notice->proposals_close_at->setTimezone($tz)->format('d/m/Y H:i') }} ·
                    {{ $notice->estimated_value !== null ? __('public_notices.index.value').' R$ '.number_format((float) $notice->estimated_value, 2, ',', '.') : __('public_notices.index.value_unknown') }}
                </p>
                @if ($item)
                    <p class="text-sm mt-2 rounded p-2 bg-surface-alt">
                        {{ __('public_notices.index.matched_item', ['number' => $item->number]) }}: {{ \Illuminate\Support\Str::limit($item->description, 200) }}
                    </p>
                @endif
                @php($left = $notice->timeUntilClose(now()))
                @if ($left === null)
                    <p class="text-sm mt-2 font-semibold">{{ __('public_notices.index.closed') }}</p>
                @elseif ($left['days'] > 0)
                    {{-- Valores são inteiros calculados no servidor; o HTML vem só da tradução. --}}
                    <p class="text-sm mt-2">{!! __('public_notices.index.time_left_days_html', ['days' => (int) $left['days'], 'hours' => (int) $left['hours']]) !!}</p>
                @else
                    <p class="text-sm mt-2">{!! __('public_notices.index.time_left_hours_html', ['hours' => (int) $left['hours'], 'minutes' => (int) $left['minutes']]) !!}</p>
                @endif
            </article>
        @empty
            <p>{{ __('public_notices.index.empty') }}</p>
        @endforelse

        {{ $notices->links() }}
    </section>
</x-layouts.app>

<x-layouts.app :title="__('search.title')">
    <x-page-header help="search" :title="__('search.title')" :breadcrumbs="[['label' => __('app.nav.dashboard_short'), 'url' => route('dashboard')], ['label' => __('search.title')]]" />

    <form method="get" action="{{ route('search.index') }}" role="search" class="flex flex-col gap-2 sm:flex-row" aria-label="{{ __('search.label') }}">
        <label for="search-q" class="sr-only">{{ __('search.placeholder') }}</label>
        <input id="search-q" type="search" name="q" value="{{ $term }}" class="input flex-1" placeholder="{{ __('search.placeholder') }}" autofocus>
        <button type="submit" class="btn btn-primary">{{ __('search.submit') }}</button>
    </form>

    @if ($tooShort)
        <p class="text-sm text-ink-muted" role="status">{{ __('search.too_short') }}</p>
    @elseif ($term !== '' && $groups === [])
        <x-empty-state :title="__('search.empty', ['term' => $term])" :text="__('search.empty_hint')" icon="search" />
    @endif

    @foreach ($groups as $key => $items)
        <section class="card" aria-labelledby="search-{{ $key }}">
            <div class="card-header">
                <h2 id="search-{{ $key }}" class="section-title">{{ __('search.groups.'.$key) }}</h2>
                <span class="badge badge-neutral tabular-nums">{{ count($items) }}</span>
            </div>
            <ul class="divide-y divide-line-soft">
                @foreach ($items as $item)
                    <li>
                        <a href="{{ $item['url'] }}" class="flex flex-col gap-0.5 px-4 py-3 hover:bg-surface-alt sm:px-5">
                            <span class="font-medium text-ink">{{ $item['label'] }}</span>
                            @if ($item['detail'])
                                <span class="break-words text-sm text-ink-muted">{{ $item['detail'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</x-layouts.app>

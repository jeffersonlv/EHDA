<x-layouts.app :title="__('public_notices.favorites.title')">
    <x-page-header :title="__('public_notices.favorites.title')" :subtitle="__('public_notices.favorites.subtitle')" />

    <p class="mb-4 flex flex-wrap gap-3 items-center">
        <a href="{{ route('public-notices.index') }}">&larr; {{ __('public_notices.favorites.back') }}</a>
    </p>

    <section aria-labelledby="pn-fav-title">
        <h2 id="pn-fav-title" class="section-title">{{ __('public_notices.favorites.results', ['count' => $notices->count()]) }}</h2>

        @forelse ($notices as $notice)
            @php($closed = $notice->proposals_close_at->lte($now))
            <article class="card card-body mb-3">
                <p class="mb-2 flex flex-wrap gap-2">
                    @if ($closed)
                        <span class="badge badge-neutral">{{ __('public_notices.favorites.closed') }}</span>
                    @else
                        <span class="badge badge-brand">{{ __('public_notices.favorites.open') }}</span>
                    @endif
                </p>
                <p class="text-sm">{{ $notice->org_name }} · {{ $notice->uf }}{{ $notice->municipality ? ' · '.$notice->municipality : '' }}</p>
                <h3 class="font-semibold mt-1">
                    <a href="{{ route('public-notices.show', $notice->uuid) }}">{{ \Illuminate\Support\Str::limit($notice->object, 220) }}</a>
                </h3>
                @php($left = $notice->timeUntilClose($now))
                <p class="text-sm mt-1 font-semibold">
                    {{ $left === null ? __('public_notices.index.closed') : ($left['days'] > 0 ? __('public_notices.index.time_left_days', $left) : __('public_notices.index.time_left_hours', $left)) }}
                </p>
                <p class="text-sm mt-1">
                    {{ $notice->modality_name }} · {{ __('public_notices.index.closes_at') }}
                    {{ $notice->proposals_close_at->setTimezone($tz)->format('d/m/Y H:i') }} ·
                    {{ $notice->estimated_value !== null ? __('public_notices.index.value').' R$ '.number_format((float) $notice->estimated_value, 2, ',', '.') : __('public_notices.index.value_unknown') }}
                </p>
                <div class="mt-3">
                    @include('public-notices._favorite-button', ['uuid' => $notice->uuid, 'favorite' => true])
                </div>
            </article>
        @empty
            <p>{{ __('public_notices.favorites.empty') }}</p>
        @endforelse
    </section>
</x-layouts.app>

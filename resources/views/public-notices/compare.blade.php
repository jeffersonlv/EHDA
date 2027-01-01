<x-layouts.app :title="__('public_notices.compare.title')">
    <x-page-header help="public_notices_compare" :title="__('public_notices.compare.title')" :subtitle="$notice->org_name" />

    <p class="mb-4">
        <a href="{{ route('public-notices.show', $notice->uuid) }}">&larr; {{ __('public_notices.compare.back') }}</a>
    </p>

    @if (session('status'))
        <p class="mb-4" role="status">{{ session('status') }}</p>
    @endif
    @if (session('error'))
        <p class="mb-4" role="alert">{{ session('error') }}</p>
    @endif

    <section class="card card-body" aria-labelledby="pn-compare-title">
        <h2 id="pn-compare-title" class="section-title">{{ __('public_notices.compare.title') }}</h2>

        @php
            $labels = [
                'description' => __('public_notices.compare.field_description'),
                'quantity' => __('public_notices.compare.field_quantity'),
                'unit' => __('public_notices.compare.field_unit'),
                'estimated_unit_price' => __('public_notices.compare.field_estimated_unit_price'),
            ];
        @endphp

        @php
            $emptyText = fn (string $field) => $field === 'source_system'
                ? __('public_notices.compare.source_unknown')
                : __('public_notices.compare.empty');
        @endphp

        @if ($diff === null)
            <p class="mt-4" role="alert">{{ __('public_notices.compare.error') }}</p>
            <p class="mt-4">
                <a href="{{ route('public-notices.items.compare', $notice->uuid) }}" class="btn btn-secondary">{{ __('public_notices.compare.button') }}</a>
            </p>
        @elseif ($diff['upToDate'])
            <p class="mt-4">{{ __('public_notices.compare.same') }}</p>
        @else
            <p class="mt-4">{{ __('public_notices.compare.ask_update') }}</p>

            @if ($diff['notice'] !== [])
                <h3 class="font-semibold mt-4">{{ __('public_notices.compare.notice_title') }}</h3>
                <ul class="space-y-3 mt-1">
                    @foreach ($diff['notice'] as $change)
                        <li class="rounded p-2 bg-surface-alt text-sm">
                            <strong>{{ __('public_notices.compare.notice_fields.'.$change['field']) }}</strong>:
                            {{ $change['stored'] ?? $emptyText($change['field']) }} ({{ __('public_notices.compare.stored') }})
                            → {{ $change['live'] ?? $emptyText($change['field']) }} ({{ __('public_notices.compare.live') }})
                        </li>
                    @endforeach
                </ul>
            @endif

            @if (! $diff['items']['upToDate'])
                <h3 class="font-semibold mt-4">{{ __('public_notices.compare.items_title') }}</h3>

                @if ($diff['items']['added'] !== [])
                    <h4 class="font-semibold mt-2">{{ __('public_notices.compare.added') }}</h4>
                    <ul class="list-disc ps-6 mt-1">
                        @foreach ($diff['items']['added'] as $item)
                            <li>{{ $item['number'] }}. {{ $item['description'] }}</li>
                        @endforeach
                    </ul>
                @endif

                @if ($diff['items']['removed'] !== [])
                    <h4 class="font-semibold mt-2">{{ __('public_notices.compare.removed') }}</h4>
                    <ul class="list-disc ps-6 mt-1">
                        @foreach ($diff['items']['removed'] as $item)
                            <li>{{ $item['number'] }}. {{ $item['description'] }}</li>
                        @endforeach
                    </ul>
                @endif

                @if ($diff['items']['changed'] !== [])
                    <h4 class="font-semibold mt-2">{{ __('public_notices.compare.changed') }}</h4>
                    <ul class="space-y-3 mt-1">
                        @foreach ($diff['items']['changed'] as $change)
                            <li class="rounded p-2 bg-surface-alt">
                                <strong>{{ $change['number'] }}. {{ $change['live']['description'] }}</strong>
                                <ul class="text-sm mt-1">
                                    @foreach ($change['fields'] as $field)
                                        <li>
                                            {{ $labels[$field] }}:
                                            {{ $change['stored'][$field] ?? '—' }} ({{ __('public_notices.compare.stored') }})
                                            → {{ $change['live'][$field] ?? '—' }} ({{ __('public_notices.compare.live') }})
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endif

            <form method="post" action="{{ route('public-notices.items.update', $notice->uuid) }}" class="mt-4">
                @csrf
                <button type="submit" class="btn btn-primary max-sm:w-full">{{ __('public_notices.compare.update') }}</button>
            </form>
        @endif
    </section>
</x-layouts.app>

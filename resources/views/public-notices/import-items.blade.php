<x-layouts.app :title="__('public_notices.import.title')">
    <x-page-header :title="__('public_notices.import.title')" :subtitle="$notice->org_name" />

    <p class="mb-4">
        <a href="{{ route('public-notices.show', $notice->uuid) }}">&larr; {{ __('public_notices.import.back') }}</a>
    </p>

    <section class="card card-body" aria-labelledby="pn-import-title">
        <h2 id="pn-import-title" class="section-title">{{ __('public_notices.import.choose') }}</h2>
        <p class="text-sm mt-1">{{ __('public_notices.import.hint') }}</p>
        <p class="mt-2">
            <a href="{{ route('public-notices.items.compare', $notice->uuid) }}" class="btn btn-secondary max-sm:w-full">{{ __('public_notices.compare.button') }}</a>
        </p>

        @if ($notice->items->isEmpty())
            <p class="mt-4">{{ $notice->items_collected_at ? __('public_notices.import.no_items') : __('public_notices.import.items_pending') }}</p>
            <p class="mt-4">
                <a href="{{ route('tenders.create', ['from_pncp' => $notice->uuid, 'items' => '']) }}" class="btn btn-secondary">{{ __('public_notices.import.continue_without_items') }}</a>
            </p>
        @else
            <form method="get" action="{{ route('tenders.create') }}" class="mt-4">
                <input type="hidden" name="from_pncp" value="{{ $notice->uuid }}">
                <ol class="list-none p-0 space-y-2">
                    @foreach ($notice->items as $item)
                        <li class="rounded p-2 bg-[var(--code)]">
                            <label class="flex gap-3 items-start">
                                <input type="checkbox" name="items[]" value="{{ $item->number }}" class="mt-1">
                                <span>
                                    <strong>{{ $item->number }}.</strong> {{ $item->description }}
                                    <span class="text-sm block">
                                        {{ $item->quantity !== null ? rtrim(rtrim((string) $item->quantity, '0'), '.') : '—' }} {{ $item->unit }}
                                        @if ($item->estimated_unit_price !== null && (float) $item->estimated_unit_price > 0)
                                            · {{ __('tenders.items.reference_short', ['value' => \App\Support\Money::format(\App\Support\Money::toCents(sprintf('%.2f', (float) $item->estimated_unit_price)))]) }}
                                        @endif
                                    </span>
                                </span>
                            </label>
                        </li>
                    @endforeach
                </ol>
                <div class="flex flex-wrap gap-3 mt-4">
                    <button type="submit" class="btn btn-primary">{{ __('public_notices.import.continue') }}</button>
                </div>
            </form>
        @endif
    </section>
</x-layouts.app>

@php
    $closed = $notice->proposals_close_at->isPast();
    $queued = $notice->itemsQueued();
@endphp
<section class="card card-body mt-4" aria-labelledby="pn-items-title" data-pn-items data-pn-items-url="{{ route('public-notices.items', $notice->uuid) }}" @if ($notice->items_collected_at === null && $queued && ! $collectionStopped && ! $closed) data-pn-items-poll @endif>
    <h2 id="pn-items-title" class="section-title">{{ __('public_notices.show.items') }}</h2>
    @if ($notice->items_collected_at === null)
        <p>{{ __('public_notices.show.items_pending') }}</p>
        @if ($closed)
            <p class="mt-2 text-sm" role="status">{{ __('public_notices.show.items_closed') }}</p>
        @elseif ($collectionStopped)
            <p class="mt-2 text-sm" role="status">{{ __('public_notices.show.items_stopped') }}</p>
        @elseif ($queued)
            <p class="mt-2 text-sm" role="status">{{ __('public_notices.show.items_queued') }}</p>
            <button type="button" class="btn btn-secondary mt-3 max-sm:w-full" data-pn-items-refresh>{{ __('public_notices.show.items_refresh') }}</button>
        @else
            <form method="post" action="{{ route('public-notices.items.request', $notice->uuid) }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-secondary max-sm:w-full" data-pn-items-request>{{ __('public_notices.show.items_fetch') }}</button>
            </form>
        @endif
    @elseif ($notice->items->isEmpty())
        <p>{{ __('public_notices.show.items_none') }}</p>
    @else
        <ol class="list-none p-0 space-y-2">
            @foreach ($notice->items as $item)
                <li class="rounded p-2 bg-[var(--code)]">
                    <strong>{{ $item->number }}.</strong> {{ $item->description }}
                    <span class="text-sm">· {{ $item->quantity !== null ? rtrim(rtrim((string) $item->quantity, '0'), '.') : '—' }} {{ $item->unit }}</span>
                </li>
            @endforeach
        </ol>
    @endif
    <p class="mt-3 text-sm text-danger-fg" role="alert" data-pn-items-error hidden>{{ __('public_notices.show.items_error') }}</p>
</section>

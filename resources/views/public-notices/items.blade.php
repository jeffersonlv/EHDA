@php
    $closed = $notice->proposals_close_at->isPast();
    $queued = $notice->itemsQueued();
@endphp
<section class="card card-body mt-4" aria-labelledby="pn-items-title" data-pn-items data-pn-items-url="{{ route('public-notices.items', $notice->uuid) }}" @if ($notice->items_collected_at === null && $queued && ! $collectionStopped && ! $closed) data-pn-items-poll @endif>
    <h2 id="pn-items-title" class="section-title">{{ __('public_notices.show.items') }}</h2>
    @if ($notice->items_collected_at === null)
        @unless ($queued)
            <p>{{ __('public_notices.show.items_pending') }}</p>
        @endunless
        @if ($closed)
            <p class="mt-2 text-sm" role="status">{{ __('public_notices.show.items_closed') }}</p>
        @elseif ($collectionStopped)
            <p class="mt-2 text-sm" role="status">{{ __('public_notices.show.items_stopped') }}</p>
        @elseif ($queued)
            <div class="flex items-center gap-3 mt-2" role="status" data-pn-items-loading>
                <span class="inline-block h-5 w-5 shrink-0 rounded-full border-2 border-current border-t-transparent motion-safe:animate-spin" aria-hidden="true"></span>
                <div>
                    <p>{{ __('public_notices.show.items_queued') }}</p>
                    <p class="text-sm mt-1">
                        {{ __('public_notices.show.items_elapsed') }}
                        <span class="tabular-nums font-semibold" data-pn-items-elapsed data-since="{{ $notice->items_for_update_at->toIso8601String() }}">--:--</span>
                    </p>
                </div>
            </div>
            <div class="mt-3 flex flex-wrap gap-3">
                <button type="button" class="btn btn-secondary max-sm:w-full" data-pn-items-refresh>{{ __('public_notices.show.items_refresh') }}</button>
                <form method="post" action="{{ route('public-notices.items.delay', ['notice' => $notice->uuid] + request()->query()) }}" class="max-sm:w-full" data-pn-items-report-form hidden>
                    @csrf
                    <input type="hidden" name="elapsed_seconds" value="0" data-pn-items-elapsed-input>
                    <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('public_notices.show.items_report') }}</button>
                </form>
            </div>
            <p class="mt-2 text-sm" role="status" data-pn-items-reported hidden>{{ __('public_notices.show.items_reported') }}</p>
        @else
            <form method="post" action="{{ route('public-notices.items.request', ['notice' => $notice->uuid] + request()->query()) }}" class="mt-3">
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

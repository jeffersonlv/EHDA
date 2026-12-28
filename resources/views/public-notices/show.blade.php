<x-layouts.app :title="$notice->object">
    <x-page-header :title="__('public_notices.show.title')" :subtitle="$notice->org_name" />

    <p class="mb-4 flex flex-wrap gap-3 items-center">
        <a href="{{ route('public-notices.index') }}">&larr; {{ __('public_notices.show.back') }}</a>
        @if ($canImport)
            <a href="{{ route('tenders.create', ['from_pncp' => $notice->uuid]) }}" class="btn btn-primary">{{ __('public_notices.show.import') }}</a>
        @endif
    </p>

    <section class="card card-body form-grid" aria-labelledby="pn-detail-title">
        <h2 id="pn-detail-title" class="section-title span-full">{{ __('public_notices.show.details') }}</h2>
        <p class="span-full">{{ $notice->object }}</p>
        <p><strong>{{ __('public_notices.show.org') }}:</strong> {{ $notice->org_name }}</p>
        <p><strong>{{ __('public_notices.show.unit') }}:</strong> {{ $notice->unit_name ?? '—' }}</p>
        <p><strong>{{ __('public_notices.show.place') }}:</strong> {{ $notice->municipality ? $notice->municipality.' / ' : '' }}{{ $notice->uf }}</p>
        <p><strong>{{ __('public_notices.show.modality') }}:</strong> {{ $notice->modality_name }}</p>
        <p><strong>{{ __('public_notices.show.number') }}:</strong> {{ $notice->number ?? '—' }}/{{ $notice->year }}</p>
        <p>
            <strong>{{ __('public_notices.show.value') }}:</strong>
            @if ($notice->estimated_value !== null)
                R$ {{ number_format((float) $notice->estimated_value, 2, ',', '.') }}
            @elseif ($notice->budget_secret)
                {{ __('public_notices.show.secret') }}
            @else
                {{ __('public_notices.show.not_informed') }}
            @endif
        </p>
        <p><strong>{{ __('public_notices.show.open_at') }}:</strong> {{ $notice->proposals_open_at?->setTimezone($tz)->format('d/m/Y H:i') ?? '—' }}</p>
        <p><strong>{{ __('public_notices.show.close_at') }}:</strong> {{ $notice->proposals_close_at->setTimezone($tz)->format('d/m/Y H:i') }}</p>
        <p class="span-full text-sm">
            <a href="{{ $notice->pncp_url }}" target="_blank" rel="noopener noreferrer">{{ __('public_notices.show.open_pncp') }}</a>
            @if ($notice->source_url)
                · <a href="{{ $notice->source_url }}" target="_blank" rel="noopener noreferrer">{{ __('public_notices.show.open_source') }}</a>
            @endif
        </p>
    </section>

    <section class="card card-body mt-4" aria-labelledby="pn-items-title">
        <h2 id="pn-items-title" class="section-title">{{ __('public_notices.show.items') }}</h2>
        @if ($notice->items_collected_at === null)
            <p>{{ __('public_notices.show.items_pending') }}</p>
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
    </section>

    <section class="card card-body mt-4" aria-labelledby="pn-files-title">
        <h2 id="pn-files-title" class="section-title">{{ __('public_notices.show.files') }}</h2>
        @if ($notice->files_collected_at === null)
            <p>{{ __('public_notices.show.files_pending') }}</p>
        @elseif ($notice->files->isEmpty())
            <p>{{ __('public_notices.show.files_none') }}</p>
        @else
            <ul class="space-y-1">
                @foreach ($notice->files as $file)
                    <li><a href="{{ $file->url }}" target="_blank" rel="noopener noreferrer">{{ $file->title }}</a>@if ($file->kind) <span class="text-sm">· {{ $file->kind }}</span>@endif</li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>

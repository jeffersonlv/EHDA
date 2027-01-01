<x-layouts.app :title="$notice->object">
    <x-page-header help="public_notices_show" :title="__('public_notices.show.title')" :subtitle="$notice->org_name" />

    <p class="mb-4 flex flex-wrap gap-3 items-center">
        <a href="{{ route('public-notices.index', request()->query()) }}">&larr; {{ __('public_notices.show.back') }}</a>
        @if ($canImport)
            <a href="{{ route('tenders.create', ['from_pncp' => $notice->uuid]) }}" class="btn btn-primary">{{ __('public_notices.show.import') }}</a>
        @endif
        <a href="{{ route('public-notices.items.compare', $notice->uuid) }}" class="btn btn-secondary">{{ __('public_notices.compare.button') }}</a>
    </p>

    <section class="card card-body mb-4 border-2 border-brand-600 flex flex-wrap items-center justify-between gap-4" aria-labelledby="pn-source-title">
        <div class="min-w-0">
            <h2 id="pn-source-title" class="section-title">{{ __('public_notices.show.source_title') }}</h2>
            @if ($notice->source_system)
                <p class="text-xl font-bold mt-1 break-words">{{ $notice->source_system }}</p>
                <p class="text-sm mt-1">{{ __('public_notices.show.source_hint') }}</p>
            @else
                <p class="text-sm mt-1">{{ __('public_notices.show.source_unknown') }}</p>
            @endif
        </div>
    </section>

    <section class="card card-body form-grid" aria-labelledby="pn-detail-title">
        <h2 id="pn-detail-title" class="section-title span-full">{{ __('public_notices.show.details') }}</h2>
        <p class="span-full">{{ $notice->object }}</p>
        @if ($notice->additional_information)
            <div class="span-full">
                <h3 class="font-semibold">{{ __('public_notices.show.additional_information') }}</h3>
                <p class="whitespace-pre-line break-words mt-1">{{ $notice->additional_information }}</p>
            </div>
        @endif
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
        <div class="span-full flex flex-wrap gap-3">
            <a href="{{ $notice->pncp_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">{{ __('public_notices.show.open_pncp') }}</a>
            @if ($notice->source_url)
                <a href="{{ $notice->source_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary">{{ __('public_notices.show.open_source') }}</a>
            @endif
        </div>
    </section>

    @include('public-notices.items', ['notice' => $notice, 'collectionStopped' => $collectionStopped])

    <section class="card card-body mt-4" aria-labelledby="pn-files-title">
        <h2 id="pn-files-title" class="section-title">{{ __('public_notices.show.files') }}</h2>
        <p class="text-sm mt-1">{{ __('public_notices.show.files_hint') }}</p>
        <p class="mt-3">
            <a href="{{ $notice->pncp_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">{{ __('public_notices.show.open_attachments') }}</a>
        </p>
    </section>

    @include('public-notices._favorite-panel', ['notice' => $notice, 'favorite' => $favorite, 'audience' => $audience])
</x-layouts.app>

@if ($paginator->hasPages())
    <nav class="flex items-center justify-between gap-3" aria-label="{{ __('app.pagination.label') }}">
        @if ($paginator->onFirstPage())
            <span class="btn btn-secondary opacity-50" aria-disabled="true">{{ __('app.pagination.previous') }}</span>
        @else
            <a class="btn btn-secondary" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('app.pagination.previous') }}</a>
        @endif
        <span class="text-sm text-ink-muted">{{ __('app.pagination.page', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>
        @if ($paginator->hasMorePages())
            <a class="btn btn-secondary" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('app.pagination.next') }}</a>
        @else
            <span class="btn btn-secondary opacity-50" aria-disabled="true">{{ __('app.pagination.next') }}</span>
        @endif
    </nav>
@endif

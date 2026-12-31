@if ($paginator->hasPages())
    {{-- Anterior / próxima com páginas numeradas a partir do tablet; no celular fica só "Página X de Y". --}}
    <nav class="flex w-full flex-wrap items-center justify-between gap-3" aria-label="{{ __('app.pagination.label') }}">
        @if ($paginator->onFirstPage())
            <span class="btn btn-secondary opacity-50" aria-disabled="true">{{ __('app.pagination.previous') }}</span>
        @else
            <a class="btn btn-secondary" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('app.pagination.previous') }}</a>
        @endif

        <ol class="hidden flex-wrap items-center gap-1 sm:flex">
            @php
                $last = max(1, $paginator->lastPage());
                // Página pedida além do fim: a janela fica na última página, sem estourar a conta.
                $current = min($paginator->currentPage(), $last);
                $from = max(1, $current - 2);
                $to = min($last, $current + 2);
            @endphp
            @if ($from > 1)
                <li><a class="btn btn-secondary min-w-touch" href="{{ $paginator->url(1) }}">1</a></li>
                @if ($from > 2)
                    <li aria-hidden="true" class="px-1 text-ink-muted">…</li>
                @endif
            @endif
            @foreach ($paginator->getUrlRange($from, $to) as $page => $url)
                <li>
                    @if ($page === $current)
                        <span class="btn btn-primary min-w-touch" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="btn btn-secondary min-w-touch" href="{{ $url }}">{{ $page }}</a>
                    @endif
                </li>
            @endforeach
            @if ($to < $last)
                @if ($to < $last - 1)
                    <li aria-hidden="true" class="px-1 text-ink-muted">…</li>
                @endif
                <li><a class="btn btn-secondary min-w-touch" href="{{ $paginator->url($last) }}">{{ $last }}</a></li>
            @endif
        </ol>

        <span class="text-sm text-ink-muted sm:hidden">{{ __('app.pagination.page', ['current' => $current ?? $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}</span>

        @if ($paginator->hasMorePages())
            <a class="btn btn-secondary" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('app.pagination.next') }}</a>
        @else
            <span class="btn btn-secondary opacity-50" aria-disabled="true">{{ __('app.pagination.next') }}</span>
        @endif
    </nav>
@endif

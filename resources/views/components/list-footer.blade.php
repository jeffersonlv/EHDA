@props(['paginator', 'label'])
{{-- Rodapé das listas: contagem + paginação (query string preservada pelo withQueryString). --}}
<div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3 sm:px-5">
    <p class="text-sm text-ink-muted">{{ $label }}</p>
    @if ($paginator->hasPages())
        {{ $paginator->links('components.pagination') }}
    @endif
</div>

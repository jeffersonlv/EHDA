{{-- Botão que recolhe/expande a barra de filtros no celular. Vai logo após a abertura do bloco com x-data="filterBar" (form ou div com class filter-panel). --}}
<button type="button" {{ $attributes->merge(['class' => 'filter-toggle']) }} x-on:click="toggle()" :aria-expanded="isExpanded()" title="{{ __('Mostrar ou ocultar filtros') }}">
    <span class="inline-flex items-center gap-2">
        {{ __('Filtros') }}
        <span class="filter-badge" x-show="count > 0" x-text="count"></span>
    </span>
    <svg class="filter-chevron h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" focusable="false"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
</button>

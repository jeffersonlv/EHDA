@props(['items'])
@php
    $bottom = array_values(array_filter($items, fn ($item) => $item['bottom']));
    // Classes literais (o Tailwind precisa enxergá-las); sem style inline por causa da CSP.
    $columns = ['grid-cols-1', 'grid-cols-2', 'grid-cols-3', 'grid-cols-4', 'grid-cols-5', 'grid-cols-6'][min(count($bottom), 5)];
@endphp
{{-- Navegação inferior (< 1024): itens "bottom" que existem + "Menu" (abre a gaveta). --}}
<nav aria-label="{{ __('app.nav.main_navigation') }}"
     class="sticky bottom-0 z-20 grid {{ $columns }} gap-1 border-t border-line bg-surface px-2 pb-2 pt-1.5 shadow-bar lg:hidden">
    @foreach ($bottom as $item)
        <a href="{{ $item['url'] }}" class="bottom-nav-item" @if ($item['active']) aria-current="page" @endif>
            <span class="relative grid">
                <x-icon :name="$item['icon']" :size="20" />
                @if ($item['badge'])
                    <span class="absolute -top-1.5 left-3.5 min-w-[1.125rem] rounded-full bg-warning-strong px-1 text-center text-[0.6875rem] font-bold leading-[1.125rem] text-on-dark">{{ $item['badge'] }}</span>
                @endif
            </span>
            <span class="max-w-full truncate">{{ $item['short'] }}</span>
        </a>
    @endforeach
    <button type="button" class="bottom-nav-item" x-on:click="toggle" x-bind:aria-expanded="expanded" aria-expanded="false" aria-controls="gaveta">
        <x-icon name="menu" :size="20" />
        <span>{{ __('app.nav.menu') }}</span>
    </button>
</nav>

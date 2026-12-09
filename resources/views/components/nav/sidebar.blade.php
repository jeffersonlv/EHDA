@props(['items', 'lockedItems' => [], 'label' => null])
<aside class="sticky top-0 hidden h-screen w-sidebar shrink-0 flex-col gap-5 overflow-y-auto border-r border-line bg-surface px-4 py-5 lg:flex">
    <div class="px-3 py-1">
        <x-logo />
    </div>
    <nav aria-label="{{ $label ?? __('app.nav.main_menu') }}" class="flex flex-col gap-0.5">
        @foreach ($items as $item)
            <x-nav.item :item="$item" />
        @endforeach
        @foreach ($lockedItems as $locked)
            <div class="nav-item cursor-not-allowed opacity-60" aria-disabled="true" title="{{ $locked['hint'] }}">
                <x-icon name="companies" />
                <span class="min-w-0 truncate">{{ $locked['label'] }}</span>
            </div>
        @endforeach
    </nav>
</aside>

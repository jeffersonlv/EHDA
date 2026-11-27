@props(['item'])
<a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
   @class(['nav-item', 'mt-4 rounded-t-none border-t border-line pt-3' => $item['separated']])>
    <x-icon :name="$item['icon']" />
    <span class="min-w-0 truncate">{{ $item['label'] }}</span>
    @if ($item['badge'])
        <span class="nav-badge">{{ $item['badge'] }}</span>
    @endif
</a>

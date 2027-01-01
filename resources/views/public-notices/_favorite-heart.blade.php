{{-- Coração no canto superior direito do cartão da lista (o cartão reserva espaço à direita, ver index). --}}
@php($label = $favorite ? __('public_notices.favorites.remove') : __('public_notices.favorites.add'))
<form method="post" action="{{ $favorite ? route('public-notices.unfavorite', $uuid) : route('public-notices.favorite', $uuid) }}" class="absolute right-3 top-3 m-0" data-favorite-region="heart" data-favorite-form>
    <input type="hidden" name="region" value="heart">
    @csrf
    @if ($favorite)
        @method('DELETE')
    @endif
    <button type="submit" class="grid h-11 w-11 place-items-center rounded-full text-brand-link hover:bg-brand-50" aria-pressed="{{ $favorite ? 'true' : 'false' }}" aria-label="{{ $label }}" title="{{ $label }}">
        <svg viewBox="0 0 24 24" class="h-6 w-6" aria-hidden="true" focusable="false" fill="{{ $favorite ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
            <path d="M12 20.5s-7.5-4.4-9.3-9C1.6 8.4 3.6 5 7 5c2.2 0 3.6 1.2 5 3 1.4-1.8 2.8-3 5-3 3.4 0 5.4 3.4 4.3 6.5-1.8 4.6-9.3 9-9.3 9z"/>
        </svg>
    </button>
</form>

@if ($favorite)
    <form method="post" action="{{ route('public-notices.unfavorite', $uuid) }}" class="inline">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-secondary" aria-pressed="true">{{ __('public_notices.favorites.remove') }}</button>
    </form>
@else
    <form method="post" action="{{ route('public-notices.favorite', $uuid) }}" class="inline">
        @csrf
        <button type="submit" class="btn btn-secondary" aria-pressed="false">{{ __('public_notices.favorites.add') }}</button>
    </form>
@endif

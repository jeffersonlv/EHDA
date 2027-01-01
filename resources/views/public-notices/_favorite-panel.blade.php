<section class="card card-body mb-4" aria-labelledby="pn-fav-panel-title" data-favorite-region="panel" data-favorite-error="{{ __('public_notices.favorites.error') }}">
    <h2 id="pn-fav-panel-title" class="section-title">{{ __('public_notices.favorites.panel_title') }}</h2>
    @if (! empty($message))
        <p class="alert alert-ok mt-2" role="status">{{ $message }}</p>
    @endif
    @php($everyone = $favorite && $audience->every(fn ($member) => $favorite->users->isEmpty() || $favorite->users->contains('id', $member->id)))
    <p class="text-sm mt-1">
        {{ $favorite ? __('public_notices.favorites.is_favorite') : __('public_notices.favorites.not_favorite') }}
    </p>

    <form method="post" action="{{ route('public-notices.favorite', $notice->uuid) }}" class="mt-3" data-favorite-form>
        @csrf
        <input type="hidden" name="region" value="panel">
        <input type="hidden" name="audience_set" value="1">
        <fieldset class="min-w-0">
            <legend class="text-base">{{ __('public_notices.favorites.audience') }}</legend>
            <p class="text-sm mt-1">{{ __('public_notices.favorites.audience_hint') }}</p>
            <div class="mt-1.5 grid grid-cols-1 gap-x-5 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($audience as $member)
                    <label class="inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                        <input type="checkbox" name="audience[]" value="{{ $member->id }}" class="checkbox" @checked($favorite && ($favorite->users->isEmpty() || $favorite->users->contains('id', $member->id)))>
                        {{ $member->name }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        @unless ($everyone)
            <div class="mt-3 flex flex-wrap gap-3">
                <button type="submit" name="scope" value="all" class="btn btn-primary">{{ __('public_notices.favorites.scope_all') }}</button>
            </div>
        @endunless
        {{-- Sem JavaScript, marcar um nome não salva sozinho: este botão salva. Com JavaScript ele fica escondido. --}}
        <noscript>
            <button type="submit" class="btn btn-secondary mt-3">{{ __('public_notices.favorites.save_audience') }}</button>
        </noscript>
    </form>

    @if ($everyone)
        <form method="post" action="{{ route('public-notices.unfavorite', $notice->uuid) }}" class="mt-3" data-favorite-form>
            @csrf
            @method('DELETE')
            <input type="hidden" name="region" value="panel">
            <button type="submit" class="btn btn-secondary">{{ __('public_notices.favorites.remove_all') }}</button>
        </form>
    @endif
</section>

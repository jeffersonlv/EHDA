<x-layouts.guest :title="__('legal.accept.title')">
    <form method="POST" action="{{ route('legal.accept.store') }}" class="flex flex-col gap-[1.125rem]" novalidate>
        @csrf
        <input type="hidden" name="version" value="{{ $version }}">

        <div>
            <h1 class="page-title">{{ __('legal.accept.title') }}</h1>
            <p class="page-subtitle">{{ $updated ? __('legal.accept.intro_updated') : __('legal.accept.intro') }}</p>
        </div>

        <ul class="flex flex-col gap-1">
            @foreach (['legal.terms' => __('legal_terms.title'), 'legal.privacy' => __('legal_privacy.title')] as $name => $label)
                <li>
                    <a href="{{ route($name) }}" target="_blank" rel="noopener" class="link link-touch gap-1.5 text-sm">
                        {{ $label }} <span class="font-normal text-ink-muted">{{ __('legal.accept.opens_new_tab') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>

        <div>
            <label class="flex min-h-touch items-start gap-2.5 text-sm text-ink">
                <input type="checkbox" name="accept" value="1" required class="checkbox mt-0.5"
                       @error('accept') aria-invalid="true" aria-describedby="accept-error" @enderror>
                <span>{{ $companyAdmin ? __('legal.accept.checkbox_admin') : __('legal.accept.checkbox') }}</span>
            </label>
            <x-input-error name="accept" />
            <x-input-error name="version" />
        </div>

        <x-button class="btn-block">{{ __('legal.accept.button') }}</x-button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4">
        @csrf
        <button type="submit" class="link inline-flex min-h-touch items-center text-[0.8125rem]">{{ __('app.nav.logout') }}</button>
    </form>
</x-layouts.guest>

@php
    $layout = $forced ? 'layouts.guest' : (auth()->user()->isPlatformAdmin() ? 'layouts.admin' : 'layouts.app');
    $title = $forced ? __('settings.password.forced_title') : __('settings.password.title');
@endphp
<x-dynamic-component :component="$layout" :title="$title">
    <form method="POST" action="{{ route('password.change.update') }}" @class(['flex flex-col gap-[1.125rem]', 'max-w-[400px]' => ! $forced]) novalidate>
        @csrf
        @method('PUT')

        <div>
            <h1 class="page-title">{{ $title }}</h1>
            <p class="page-subtitle">{{ $forced ? __('settings.password.forced_text') : __('settings.password.text') }}</p>
        </div>

        <div>
            <x-label for="current_password" required>{{ __('settings.password.current') }}</x-label>
            <x-password-input name="current_password" autocomplete="current-password" />
            <x-input-error name="current_password" />
        </div>

        <div>
            <x-label for="password" required>{{ __('settings.password.new') }}</x-label>
            <x-password-input name="password" autocomplete="new-password" describedby="password-hint" />
            <p id="password-hint" class="field-hint">{{ __('settings.password.hint') }}</p>
            <x-input-error name="password" />
        </div>

        <div>
            <x-label for="password_confirmation" required>{{ __('app.auth.password_confirmation') }}</x-label>
            <x-password-input name="password_confirmation" autocomplete="new-password" />
        </div>

        <x-button class="btn-block">{{ __('settings.password.save') }}</x-button>
    </form>

    @if ($forced)
        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit" class="link inline-flex min-h-touch items-center text-[0.8125rem]">{{ __('app.nav.logout') }}</button>
        </form>
    @endif
</x-dynamic-component>

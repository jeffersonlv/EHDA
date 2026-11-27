<x-layouts.guest :title="__('app.auth.reset_title')">
    <form method="POST" action="{{ route('password.store') }}" class="flex flex-col gap-[1.125rem]" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div>
            <h1 class="page-title">{{ __('app.auth.reset_title') }}</h1>
            <p class="page-subtitle">{{ __('app.auth.reset_text') }}</p>
        </div>

        <div>
            <x-label for="email" required>{{ __('app.auth.email') }}</x-label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username" maxlength="190"
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror class="input">
            <x-input-error name="email" />
        </div>

        <div>
            <x-label for="password" required>{{ __('app.auth.password') }}</x-label>
            <x-password-input name="password" autocomplete="new-password" describedby="password-hint" />
            <p id="password-hint" class="field-hint">{{ __('app.auth.password_hint') }}</p>
            <x-input-error name="password" />
        </div>

        <div>
            <x-label for="password_confirmation" required>{{ __('app.auth.password_confirmation') }}</x-label>
            <x-password-input name="password_confirmation" autocomplete="new-password" />
        </div>

        <x-button class="btn-block">{{ __('app.auth.reset_button') }}</x-button>

        <a href="{{ route('login') }}" class="link inline-flex min-h-touch items-center self-start text-[0.8125rem]">{{ __('app.auth.back_to_login') }}</a>
    </form>
</x-layouts.guest>

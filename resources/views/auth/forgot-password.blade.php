<x-layouts.guest :title="__('app.auth.forgot_title')">
    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-[1.125rem]" novalidate>
        @csrf

        <div>
            <h1 class="page-title">{{ __('app.auth.forgot_title') }}</h1>
            <p class="page-subtitle">{{ __('app.auth.forgot_text') }}</p>
        </div>

        <div>
            <x-label for="email" required>{{ __('app.auth.email') }}</x-label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" maxlength="190"
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror class="input">
            <x-input-error name="email" />
        </div>

        <x-button class="btn-block">{{ __('app.auth.forgot_button') }}</x-button>

        <a href="{{ route('login') }}" class="link inline-flex min-h-touch items-center self-start text-[0.8125rem]">{{ __('app.auth.back_to_login') }}</a>
    </form>
</x-layouts.guest>

<x-layouts.guest :title="__('app.auth.login_title')">
    <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-[1.125rem]" novalidate>
        @csrf

        <div>
            <h1 class="page-title">{{ __('app.auth.login_title') }}</h1>
            <p class="page-subtitle">{{ __('app.auth.login_hint') }}</p>
        </div>

        <div>
            <x-label for="email" required>{{ __('app.auth.email') }}</x-label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" maxlength="190"
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror class="input">
            <x-input-error name="email" />
        </div>

        <div>
            <x-label for="password" required>{{ __('app.auth.password') }}</x-label>
            <x-password-input name="password" autocomplete="current-password" />
            <x-input-error name="password" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <label class="inline-flex min-h-touch items-center gap-2 text-sm text-ink lg:min-h-[2rem]">
                <input type="checkbox" name="remember" value="1" class="checkbox" @checked(old('remember'))>
                {{ __('app.auth.remember') }}
            </label>
            <a href="{{ route('password.request') }}" class="link inline-flex min-h-touch items-center text-[0.8125rem] lg:min-h-[2rem]">{{ __('app.auth.forgot') }}</a>
        </div>

        <x-button class="btn-block">{{ __('app.auth.login_button') }}</x-button>

        <p class="text-[0.8125rem] text-ink-muted">{{ __('app.auth.no_access') }}</p>

        <a href="{{ route('legal.terms') }}" class="link link-touch self-start text-[0.8125rem]">{{ __('legal.nav') }}</a>
    </form>
</x-layouts.guest>

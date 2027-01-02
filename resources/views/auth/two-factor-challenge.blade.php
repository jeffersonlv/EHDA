<x-layouts.guest :title="__('two_factor.title')">
    <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="flex flex-col gap-[1.125rem]" novalidate>
        @csrf

        <div>
            <h1 class="page-title">{{ __('two_factor.title') }}</h1>
            <p class="page-subtitle">{{ __($recovery ? 'two_factor.ask_recovery' : 'two_factor.ask_app') }}</p>
        </div>

        <div>
            <x-label for="code" required>{{ __($recovery ? 'two_factor.recovery_code' : 'two_factor.code') }}</x-label>
            <input id="code" name="code" type="text" required autofocus maxlength="20"
                   @if ($recovery) autocomplete="off" autocapitalize="off" spellcheck="false" @else autocomplete="one-time-code" inputmode="numeric" @endif
                   @error('code') aria-invalid="true" aria-describedby="code-error" @enderror class="input">
            <x-input-error name="code" />
        </div>

        <x-button class="btn-block">{{ __('app.auth.login_button') }}</x-button>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('two-factor.challenge', $recovery ? [] : ['recovery' => 1]) }}" class="link inline-flex min-h-touch items-center text-[0.8125rem]">{{ __($recovery ? 'two_factor.use_app' : 'two_factor.use_recovery') }}</a>
            <a href="{{ route('login') }}" class="link inline-flex min-h-touch items-center text-[0.8125rem]">{{ __('app.auth.back_to_login') }}</a>
        </div>
    </form>
</x-layouts.guest>

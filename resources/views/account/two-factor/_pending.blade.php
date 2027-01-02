<form method="POST" action="{{ route('account.two-factor.confirm') }}" class="flex flex-col gap-[1.125rem]" novalidate>
    @csrf
    <div class="flex flex-col gap-3 text-sm">
        <p>{{ __('two_factor.step_scan') }}</p>
        <img src="{{ $image }}" alt="{{ __('two_factor.qr_alt') }}" width="200" height="200" class="self-center rounded-md border border-line">
        <p><a href="{{ $url }}" class="link">{{ __('two_factor.open_app') }}</a></p>
        <p>{{ __('two_factor.manual_key') }} <code class="select-all break-all font-mono">{{ $pending->secret }}</code></p>
        <p>{{ __('two_factor.step_code') }}</p>
    </div>
    <div>
        <x-label for="code" required>{{ __('two_factor.code') }}</x-label>
        <input id="code" name="code" type="text" required maxlength="20" inputmode="numeric" autocomplete="one-time-code"
               @error('code') aria-invalid="true" aria-describedby="code-error" @enderror class="input">
        <x-input-error name="code" />
    </div>
    <x-button class="btn-block">{{ __('two_factor.confirm') }}</x-button>
</form>

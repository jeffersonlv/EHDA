@props(['credential', 'title'])
{{-- Credencial provisória mostrada uma vez. Copiar por Alpine (clipboard do navegador), sem biblioteca. --}}
<section class="card" x-data="credentialCopy" data-copy="{{ __('settings.credentials.copy') }}" data-copied="{{ __('settings.credentials.copied') }}">
    <div class="card-body flex flex-col gap-4">
        <div>
            <p class="field-label">{{ __('settings.credentials.email') }}</p>
            <p class="mt-1 break-all text-sm">{{ $credential['email'] }}</p>
        </div>
        <div>
            <p class="field-label" id="credential-password-label">{{ __('settings.credentials.password') }}</p>
            <div class="mt-1.5 flex flex-wrap items-center gap-3">
                <code x-ref="secret" aria-labelledby="credential-password-label" class="select-all break-all rounded-md border border-line bg-surface-alt px-3 py-2 font-mono text-lg tracking-wider">{{ $credential['password'] }}</code>
                <button type="button" x-on:click="copy" x-text="label" class="btn btn-secondary">{{ __('settings.credentials.copy') }}</button>
            </div>
            <p class="sr-only" role="status" x-text="status"></p>
        </div>
        <p class="alert alert-warn" role="note">{{ __('settings.credentials.once') }}</p>
        <p class="text-sm text-ink-muted">{{ __('settings.credentials.expires', ['date' => \Illuminate\Support\Carbon::createFromTimestamp($credential['expires_at'], config('ehda.default_timezone'))->format(__('app.formats.date'))]) }}</p>
    </div>
</section>

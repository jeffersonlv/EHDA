{{-- Códigos de reserva, mostrados uma vez. Copiar usa o mesmo componente da senha provisória. --}}
<section class="card" x-data="credentialCopy" data-copy="{{ __('settings.credentials.copy') }}" data-copied="{{ __('settings.credentials.copied') }}">
    <div class="card-body flex flex-col gap-3">
        <h2 class="font-semibold">{{ __('two_factor.recovery_title') }}</h2>
        <p class="alert alert-warn" role="note">{{ __('two_factor.recovery_once') }}</p>
        <pre x-ref="secret" class="select-all columns-2 rounded-md border border-line bg-surface-alt px-4 py-3 text-center font-mono leading-loose">{{ implode("\n", $newCodes) }}</pre>
        <button type="button" x-on:click="copy" x-text="label" class="btn btn-secondary self-start">{{ __('settings.credentials.copy') }}</button>
        <p class="sr-only" role="status" x-text="status"></p>
    </div>
</section>

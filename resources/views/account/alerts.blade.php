<x-layouts.app :title="__('digest.preferences.title')">
    <form method="POST" action="{{ route('account.alerts.update') }}" class="flex max-w-[560px] flex-col gap-5" novalidate>
        @csrf
        @method('PUT')

        <div>
            <h1 class="page-title">{{ __('digest.preferences.title') }}</h1>
            <p class="page-subtitle">{{ __('digest.preferences.text') }}</p>
        </div>

        @if ($types === [])
            <div class="alert alert-warn" role="status"><p>{{ __('digest.preferences.none_visible') }}</p></div>
        @else
            <section class="card">
                <div class="card-body flex flex-col gap-4">
                    <label class="flex min-h-touch items-start gap-3 text-sm lg:min-h-[2.5rem]">
                        <input type="checkbox" class="checkbox mt-0.5" name="enabled" value="1" @checked(old('enabled', $user->digest_enabled ? '1' : null) !== null)>
                        <span>
                            <span class="block font-semibold">{{ __('digest.preferences.enabled') }}</span>
                            <span class="block text-ink-muted [overflow-wrap:anywhere]">{{ __('digest.preferences.enabled_hint', ['email' => $user->email]) }}</span>
                        </span>
                    </label>

                    <fieldset class="flex flex-col gap-1 border-t border-line-soft pt-4">
                        <legend class="field-label mb-1">{{ __('digest.preferences.types') }}</legend>
                        @foreach ($types as $type)
                            <label class="flex min-h-touch items-center gap-3 text-sm lg:min-h-[2.5rem]">
                                <input type="checkbox" class="checkbox" name="types[]" value="{{ $type->value }}" @checked(is_array(old('types')) ? in_array($type->value, old('types'), true) : $user->wantsDigestType($type))>
                                {{ $type->label() }}
                            </label>
                        @endforeach
                        <x-input-error name="types" />
                    </fieldset>
                </div>
            </section>

            <div><x-button class="max-sm:w-full">{{ __('digest.preferences.save') }}</x-button></div>
        @endif
    </form>

{{-- ADR-0021: aviso de Web Push neste navegador (não é preferência de e-mail). --}}
<section class="card mt-6 max-w-[560px]" hidden x-data="pushOptIn" data-vapid="{{ config('webpush.vapid.public_key') }}" data-store-url="{{ route('account.push.store') }}" data-destroy-url="{{ route('account.push.destroy') }}" data-not-configured="{{ __('push.optin.not_configured') }}" data-error="{{ __('push.optin.error') }}" data-click-again="{{ __('push.optin.click_again') }}" data-dismissed="{{ __('push.optin.dismissed') }}">
    <div class="card-body flex flex-col gap-3">
        <div>
            <h2 class="font-semibold">{{ __('push.optin.title') }}</h2>
            <p class="text-sm text-ink-muted">{{ __('push.optin.text') }}</p>
        </div>
        <p x-show="unsupported" class="alert alert-warn" role="status"><span>{{ __('push.optin.unsupported') }}</span></p>
        <p x-show="denied" class="alert alert-warn" role="status"><span>{{ __('push.optin.denied') }}</span></p>
        <p x-show="error" x-text="error" class="alert alert-warn" role="alert"></p>
        <div x-show="!unsupported" class="flex flex-wrap gap-2">
            <button type="button" class="btn btn-secondary max-sm:w-full" x-show="!subscribed" x-on:click="enable" x-bind:disabled="busy">{{ __('push.optin.enable') }}</button>
            <button type="button" class="btn btn-secondary max-sm:w-full" x-show="subscribed" x-on:click="disable" x-bind:disabled="busy">{{ __('push.optin.disable') }}</button>
            <form method="POST" action="{{ route('account.push.test') }}" x-show="subscribed">
                @csrf
                <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('push.optin.test') }}</button>
            </form>
        </div>
    </div>
</section>
</x-layouts.app>

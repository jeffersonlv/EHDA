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
</x-layouts.app>

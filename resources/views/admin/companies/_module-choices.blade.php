{{-- Módulos com que a empresa nova já começa (ADR-0027). $modules: catálogo de config/addons.php. --}}
<section class="card">
    <fieldset class="card-body">
        <legend class="sr-only">{{ __('addons.title') }}</legend>
        <h2 class="section-title" aria-hidden="true">{{ __('addons.title') }}</h2>
        <p class="mt-1 text-sm text-ink-muted">{{ __('addons.choose_intro') }} {{ __('addons.always_on') }}</p>
        <div class="mt-4 flex flex-col gap-3">
            @foreach ($modules as $module => $definition)
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="modules[]" value="{{ $module }}" class="checkbox mt-0.5" @checked(in_array($module, (array) old('modules', []), true))>
                    <span class="min-w-0 text-sm">
                        <strong class="font-semibold">{{ $definition['label'] }}</strong>
                        <span class="block text-ink-muted">{{ __('addons.descriptions.'.$module) }}</span>
                    </span>
                </label>
            @endforeach
        </div>
    </fieldset>
</section>

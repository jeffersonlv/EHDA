{{-- Módulos liberados por empresa (ADR-0023, ADR-0027). --}}
@inject('addons', 'App\Services\Addons\ModuleActivation')
@php($states = $addons->states($company))
<section class="card" aria-labelledby="company-modules-title">
    <div class="card-header">
        <h2 id="company-modules-title" class="section-title">{{ __('addons.title') }}</h2>
    </div>
    <p class="px-4 pt-4 text-sm text-ink-muted sm:px-5">{{ __('addons.intro') }} {{ __('addons.always_on') }}</p>
    @error('active')
        <p class="px-4 pt-3 text-sm text-danger-fg sm:px-5" role="alert">{{ $message }}</p>
    @enderror
    <ul class="divide-y divide-line-soft">
        @foreach ($addons->catalog() as $module => $definition)
            @php($action = route('admin.companies.plan.modules', [$company, $module]))
            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-5">
                <div class="min-w-0 flex-1 basis-64">
                    <p class="flex flex-wrap items-center gap-2">
                        <strong class="font-semibold">{{ $definition['label'] }}</strong>
                        <span class="badge {{ $states[$module] ? 'badge-success' : 'badge-neutral' }}">{{ __($states[$module] ? 'addons.state_on' : 'addons.state_off') }}</span>
                    </p>
                    <p class="mt-1 text-sm text-ink-muted">{{ __('addons.descriptions.'.$module) }}</p>
                    <p class="mt-1 text-xs text-ink-muted">{{ $addons->pricing($company, $module)['label'] }}</p>
                </div>
                @if ($states[$module])
                    <x-confirm-form :action="$action" :confirm="__('addons.confirm_deactivate', ['module' => $definition['label']])">
                        <input type="hidden" name="active" value="0">
                        <button type="submit" class="btn btn-secondary">{{ __('addons.deactivate') }}<span class="sr-only"> {{ $definition['label'] }}</span></button>
                    </x-confirm-form>
                @else
                    <form method="POST" action="{{ $action }}">
                        @csrf
                        <input type="hidden" name="active" value="1">
                        <button type="submit" class="btn btn-primary">{{ __('addons.activate') }}<span class="sr-only"> {{ $definition['label'] }}</span></button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
</section>

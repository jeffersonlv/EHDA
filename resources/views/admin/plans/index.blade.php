<x-layouts.admin :title="__('plans.limits.title')">
    <x-page-header help="admin_plans" :title="__('plans.limits.title')" :subtitle="__('plans.limits.subtitle')" />

    <div class="flex flex-col gap-5">
        @foreach ($plans as $plan)
            <section class="card" aria-labelledby="plan-{{ $plan['key'] }}">
                <div class="card-body flex flex-col gap-3">
                    <div>
                        <h2 id="plan-{{ $plan['key'] }}" class="text-base font-semibold">{{ $plan['label'] }}</h2>
                        <p class="mt-1 text-sm tabular-nums text-ink-muted">{{ __('plans.limits.current', ['mb' => number_format($plan['storage_mb'], 0, ',', '.')]) }}</p>
                    </div>

                    @if (! $plan['upload'])
                        <p class="text-sm">{{ __('plans.limits.no_upload') }}</p>
                    @else
                        <form method="POST" action="{{ route('admin.plans.update', $plan['key']) }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                            @csrf
                            @method('PUT')
                            <div class="min-w-0">
                                <label for="storage-mb-{{ $plan['key'] }}" class="field-label">{{ __('plans.limits.field') }}</label>
                                <input id="storage-mb-{{ $plan['key'] }}" name="storage_mb" type="number" inputmode="numeric" min="0" max="{{ \App\Services\Plans\PlanCatalog::MAX_STORAGE_MB }}" step="1" value="{{ $plan['storage_mb'] }}" class="input" required aria-describedby="storage-mb-{{ $plan['key'] }}-hint" @error('storage_mb', 'plan_'.$plan['key']) aria-invalid="true" @enderror>
                                <p id="storage-mb-{{ $plan['key'] }}-hint" class="field-hint">{{ __('plans.limits.hint') }}</p>
                                @error('storage_mb', 'plan_'.$plan['key'])
                                    <p class="field-error">{{ $message }}</p>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-primary">{{ __('plans.limits.save') }}</button>
                        </form>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
</x-layouts.admin>

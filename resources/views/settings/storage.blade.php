<x-layouts.app :title="__('storage.title')">
    <x-page-header help="settings_storage" :title="__('storage.title')" :subtitle="__('storage.subtitle')" />

    <x-settings.tabs active="storage" />

    @error('quota')
        <div class="card mb-4" role="alert">
            <div class="card-body text-sm text-danger-fg">{{ $message }}</div>
        </div>
    @enderror

    <section class="card" aria-labelledby="storage-title">
        <div class="card-body flex flex-col gap-4">
            <div>
                <h2 id="storage-title" class="text-base font-semibold">{{ __('storage.title') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">{{ __('storage.plan_is', ['plan' => $summary['plan']]) }}</p>
            </div>

            @if (! $summary['can_upload'] && $summary['quota'] === 0)
                <p class="text-sm">{{ __('storage.no_upload') }}</p>
            @else
                <progress class="h-3 w-full" max="100" value="{{ $summary['percent'] }}" aria-label="{{ __('storage.bar_label') }}">{{ $summary['percent'] }}%</progress>
                <p class="text-sm tabular-nums">{{ __('storage.usage', ['used' => $usedMb, 'quota' => $quotaMb, 'percent' => $summary['percent']]) }}</p>

                @if ($summary['level'] === 'warning')
                    <p class="rounded-md border border-line p-3 text-sm" role="status">{{ __('storage.alerts.warning') }}</p>
                @elseif ($summary['level'] === 'critical')
                    <p class="rounded-md border border-line p-3 text-sm font-medium" role="alert">{{ __('storage.alerts.critical') }}</p>
                @elseif ($summary['level'] === 'full')
                    <p class="rounded-md border border-line p-3 text-sm font-medium" role="alert">{{ __('storage.alerts.full') }}</p>

                    @if ($canRequest)
                        <form method="POST" action="{{ route('settings.storage.quota_request') }}" class="flex flex-col gap-2">
                            @csrf
                            <button type="submit" class="btn btn-primary self-start">{{ __('storage.request.button') }}</button>
                            <p class="text-xs text-ink-muted">{{ __('storage.request.note') }}</p>
                        </form>
                    @else
                        <p class="text-sm text-ink-muted">{{ __('storage.request.admin_only') }}</p>
                    @endif
                @endif
            @endif
        </div>
    </section>
</x-layouts.app>

<x-layouts.app :title="__('app.ux.notifications')">
    <x-page-header :title="__('app.ux.notifications')" :breadcrumbs="[['label' => __('app.nav.dashboard_short'), 'url' => route('dashboard')], ['label' => __('app.ux.notifications')]]" :subtitle="__('dashboard.attention.hint')" />

    <form method="get" action="{{ route('notifications.index') }}" class="card card-body flex flex-wrap items-end gap-3" x-data="autoSubmit" x-on:change="submit">
        <div class="flex min-w-0 flex-1 flex-col gap-1">
            <label for="tipo" class="field-label">{{ __('app.ux.notification_kind') }}</label>
            <select id="tipo" name="tipo" class="input" x-picker>
                <option value="">{{ __('app.ux.all_kinds') }}</option>
                @foreach ($kinds as $key)
                    <option value="{{ $key }}" @selected($kind === $key)>{{ __('app.ux.kinds.'.$key) }}</option>
                @endforeach
            </select>
        </div>
        <noscript><button type="submit" class="btn btn-secondary">{{ __('app.actions.filter') }}</button></noscript>
    </form>

    <section class="card" aria-labelledby="notifications-title">
        <div class="card-header">
            <h2 id="notifications-title" class="section-title">{{ __('app.ux.notifications') }}</h2>
            <span class="badge badge-neutral tabular-nums">{{ count($alerts) }}</span>
        </div>
        @if ($alerts === [])
            <x-empty-state :title="__('dashboard.attention.empty')" />
        @else
            <ul class="divide-y divide-line-soft">
                @foreach ($alerts as $alert)
                    <li data-alert="{{ $alert['kind'] }}">
                        <a href="{{ $alert['href'] }}" class="flex flex-col gap-1 px-4 py-3 hover:bg-surface-alt sm:px-5">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="badge {{ $alert['tone'] === 'warning' ? 'badge-warning' : 'badge-neutral' }}">{{ $alert['tag'] }}</span>
                                <span class="font-medium text-ink">{{ $alert['title'] }}</span>
                            </span>
                            <span class="break-words text-sm text-ink-muted">{{ $alert['detail'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.app>

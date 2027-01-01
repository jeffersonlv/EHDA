<x-layouts.app :title="__('app.ux.notifications')">
    <x-page-header help="notifications" :title="__('app.ux.notifications')" :breadcrumbs="[['label' => __('app.nav.dashboard_short'), 'url' => route('dashboard')], ['label' => __('app.ux.notifications')]]" :subtitle="__('dashboard.attention.hint')" />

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
            <div class="flex min-w-0 items-baseline gap-2">
                <h2 id="notifications-title" class="section-title">{{ __('app.ux.notifications') }}</h2>
                <span class="badge badge-neutral tabular-nums" data-unread-count>{{ trans_choice('app.ux.unread_count', $unread, ['count' => $unread]) }}</span>
            </div>
        </div>
        @if ($alerts === [])
            <x-empty-state :title="__('dashboard.attention.empty')" />
        @else
            <form method="post" action="{{ route('notifications.mark') }}" class="flex flex-col" id="notifications-form">
                @csrf
                <div class="flex flex-wrap gap-2 border-b border-line-soft px-4 py-3 sm:px-5">
                    <button type="submit" name="state" value="read" class="btn btn-secondary">{{ __('app.ux.mark_read') }}</button>
                    <button type="submit" name="state" value="unread" class="btn btn-secondary">{{ __('app.ux.mark_unread') }}</button>
                </div>
                <ul class="divide-y divide-line-soft">
                    @foreach ($alerts as $alert)
                        <li data-alert="{{ $alert['kind'] }}" @class(['opacity-60' => $alert['read']])>
                            <label class="flex cursor-pointer items-start gap-3 px-4 py-3 hover:bg-surface-alt sm:px-5">
                                <input type="checkbox" name="keys[]" value="{{ $alert['key'] }}" class="mt-1 h-5 w-5 shrink-0" aria-label="{{ $alert['title'] }}">
                                <span class="flex min-w-0 flex-1 flex-col gap-1">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="badge {{ $alert['tone'] === 'warning' ? 'badge-warning' : 'badge-neutral' }}">{{ $alert['tag'] }}</span>
                                        @if ($alert['read'])
                                            <span class="badge badge-neutral">{{ __('app.ux.read') }}</span>
                                        @endif
                                        <a href="{{ $alert['href'] }}" class="link link-touch font-medium">{{ $alert['title'] }}</a>
                                    </span>
                                    <span class="break-words text-sm text-ink-muted">{{ $alert['detail'] }}</span>
                                </span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            </form>
        @endif
    </section>
</x-layouts.app>

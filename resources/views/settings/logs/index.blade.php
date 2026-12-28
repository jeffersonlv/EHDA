<x-layouts.app :title="__('settings.logs.title')">
    <x-page-header help="settings_logs" :title="__('settings.title')" :subtitle="__('settings.subtitle')" />

    <x-settings.tabs active="logs" />

    <section class="card">
        <form method="GET" action="{{ route('settings.logs.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="filter-field">
                <label for="user" class="field-label">{{ __('settings.logs.filters.user') }}</label>
                <select x-picker id="user" name="user" class="input">
                    <option value="">{{ __('settings.logs.filters.all_users') }}</option>
                    @foreach ($users as $option)
                        <option value="{{ $option->uuid }}" @selected(($filters['user'] ?? null) === $option->uuid)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-grow">
                <label for="action" class="field-label">{{ __('settings.logs.filters.action') }}</label>
                <select x-picker id="action" name="action" class="input">
                    <option value="">{{ __('settings.logs.filters.all_actions') }}</option>
                    @foreach ($actions as $code => $label)
                        <option value="{{ $code }}" @selected(($filters['action'] ?? null) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="from" class="field-label">{{ __('settings.logs.filters.from') }}</label>
                <input id="from" name="from" type="date" data-filter-group="date" value="{{ $filters['from'] ?? '' }}" class="input">
            </div>
            <div class="filter-field">
                <label for="to" class="field-label">{{ __('settings.logs.filters.to') }}</label>
                <input id="to" name="to" type="date" data-filter-group="date" value="{{ $filters['to'] ?? '' }}" class="input">
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ route('settings.logs.index') }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        @if ($logs->isEmpty())
            <x-empty-state :title="__('settings.logs.empty_title')" :text="__('settings.logs.empty_text')" />
        @else
            <table class="rtable rtable-wide">
                <thead>
                    <tr>
                        <th scope="col">{{ __('settings.logs.columns.when') }}</th>
                        <th scope="col">{{ __('settings.logs.columns.who') }}</th>
                        <th scope="col">{{ __('settings.logs.columns.action') }}</th>
                        <th scope="col">{{ __('settings.logs.columns.subject') }}</th>
                        <th scope="col">{{ __('settings.logs.columns.details') }}</th>
                        <th scope="col">{{ __('settings.logs.columns.ip') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td data-label="{{ __('settings.logs.columns.when') }}" class="whitespace-nowrap tabular-nums">{{ $log->created_at->timezone($timezone)->format(__('app.formats.datetime')) }}</td>
                            <td data-label="{{ __('settings.logs.columns.who') }}">{{ \App\Support\AuditLabels::actor($log) }}</td>
                            <td data-label="{{ __('settings.logs.columns.action') }}" class="cell-main">{{ \App\Support\AuditLabels::describe($log, $subjectNames) }}</td>
                            <td data-label="{{ __('settings.logs.columns.subject') }}">{{ \App\Support\AuditLabels::subject($log) }}</td>
                            <td data-label="{{ __('settings.logs.columns.details') }}">
                                @if ($detail = \App\Support\AuditLabels::details($log))
                                    <span class="text-sm text-ink-muted">{{ $detail }}</span>
                                @else
                                    <span class="text-ink-muted">—</span>
                                @endif
                            </td>
                            <td data-label="{{ __('settings.logs.columns.ip') }}" class="tabular-nums">{{ $log->ip ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-list-footer :paginator="$logs" :label="trans_choice('settings.logs.count', $logs->total(), ['count' => $logs->total()])" />
        @endif
    </section>
</x-layouts.app>

<x-layouts.settings :routes="$routes" :title="__('settings.users.title')">
    <x-page-header help="settings_users" :title="__('settings.title')" :subtitle="__('settings.subtitle')">
        <x-slot:actions>
            <a href="{{ $routes->url('users.create') }}" class="btn btn-primary">{{ __('settings.users.new') }}</a>
        </x-slot:actions>
    </x-page-header>

    <x-settings.tabs active="users" :routes="$routes" />

    <section class="card">
        <form method="GET" action="{{ $routes->url('users.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __('settings.users.search_placeholder') }}">
            </div>
            <div class="filter-field">
                <label for="status" class="field-label">{{ __('settings.users.columns.status') }}</label>
                <select x-picker id="status" name="status" class="input">
                    <option value="">{{ __('settings.users.all_status') }}</option>
                    @foreach (['active', 'inactive'] as $status)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ __("settings.users.status.{$status}") }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ $routes->url('users.index') }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        @if ($users->isEmpty())
            <x-empty-state :title="__('settings.users.empty_title')" />
        @else
            <table class="rtable rtable-wide">
                <thead>
                    <tr>
                        <th scope="col">{{ __('settings.users.columns.user') }}</th>
                        <th scope="col">{{ __('settings.users.columns.role') }}</th>
                        <th scope="col">{{ __('settings.users.columns.overrides') }}</th>
                        <th scope="col">{{ __('settings.users.columns.status') }}</th>
                        <th scope="col">{{ __('settings.users.columns.last_login') }}</th>
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $row)
                        @php
                            $isMe = $row->is(auth()->user());
                            $isOnlyAdmin = $row->getKey() === $onlyAdminId;
                        @endphp
                        <tr>
                            <td data-label="{{ __('settings.users.columns.user') }}" class="cell-main">
                                <span class="flex min-w-0 flex-col">
                                    <a href="{{ $routes->url('users.edit', $row) }}" class="link link-touch">{{ $row->name }}@if ($isMe) <span class="font-normal text-ink-muted">{{ __('settings.users.you') }}</span>@endif</a>
                                    <span class="break-all text-xs text-ink-muted">{{ $row->email }}</span>
                                    @if ($row->must_change_password)
                                        <span class="badge badge-warning mt-1 justify-self-start">{{ __('settings.users.must_change') }}</span>
                                    @endif
                                    @if ($row->active_two_factor_exists)
                                        <span class="badge badge-success mt-1 self-start">{{ __('two_factor.badge') }}</span>
                                    @endif
                                    @if ($isOnlyAdmin)
                                        <span class="mt-1 text-xs text-ink-muted">{{ __('settings.users.last_admin', ['name' => $row->name]) }}</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="{{ __('settings.users.columns.role') }}">{{ $row->role->name }}</td>
                            <td data-label="{{ __('settings.users.columns.overrides') }}">
                                @if ($row->role->isSystemAdmin())
                                    {{ __('settings.users.overrides_admin') }}
                                @elseif ($row->permission_overrides_count === 0)
                                    {{ __('settings.users.overrides_none') }}
                                @else
                                    {{ trans_choice('settings.users.overrides_count', $row->permission_overrides_count, ['count' => $row->permission_overrides_count]) }}
                                @endif
                            </td>
                            <td data-label="{{ __('settings.users.columns.status') }}">
                                <span @class(['badge justify-self-start', 'badge-success' => $row->active, 'badge-neutral' => ! $row->active])>{{ $row->active ? __('settings.users.status.active') : __('settings.users.status.inactive') }}</span>
                            </td>
                            <td data-label="{{ __('settings.users.columns.last_login') }}" class="whitespace-nowrap tabular-nums">{{ $row->last_login_at?->timezone($routes->timezone())->format(__('app.formats.datetime')) ?? __('settings.users.never') }}</td>
                            <td @class(['cell-actions', 'cell-actions-wrap' => $routes->platform()])>
                                <x-row-actions :edit-url="$routes->url('users.edit', $row)" :name="$row->name">
                                    @unless ($row->role->isSystemAdmin())
                                        <a href="{{ $routes->url('users.permissions.edit', $row) }}" class="btn btn-secondary">{{ __('settings.users.permissions') }}<span class="sr-only"> {{ $row->name }}</span></a>
                                    @endunless
                                    @if ($row->active)
                                        @unless ($isMe || $isOnlyAdmin)
                                            <x-confirm-form :action="$routes->url('users.active', $row)" method="PATCH" :confirm="__('settings.users.confirm_deactivate', ['name' => $row->name])">
                                                <input type="hidden" name="active" value="0">
                                                <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('settings.users.deactivate') }}<span class="sr-only"> {{ $row->name }}</span></button>
                                            </x-confirm-form>
                                        @endunless
                                    @else
                                        <form method="POST" action="{{ $routes->url('users.active', $row) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="active" value="1">
                                            <button type="submit" class="btn btn-secondary">{{ __('settings.users.activate') }}<span class="sr-only"> {{ $row->name }}</span></button>
                                        </form>
                                    @endif
                                    @if ($row->active_two_factor_exists && ! $isMe)
                                        <x-confirm-form :action="$routes->url('users.two-factor.reset', $row)" method="DELETE" :confirm="__('two_factor.reset_confirm', ['name' => $row->name])">
                                            <button type="submit" class="btn btn-secondary">{{ __('two_factor.reset') }}<span class="sr-only"> {{ $row->name }}</span></button>
                                        </x-confirm-form>
                                    @endif
                                    @unless ($isMe)
                                        <x-confirm-form :action="$routes->url('users.reset-password', $row)" :confirm="__('settings.users.confirm_reset', ['name' => $row->name])">
                                            <button type="submit" class="btn btn-secondary">{{ __('settings.users.reset_password') }}<span class="sr-only"> {{ $row->name }}</span></button>
                                        </x-confirm-form>
                                    @endunless
                                    @if ($routes->platform() && $row->active && $routes->company()->isActive() && ! $row->isPlatformAdmin())
                                        <x-confirm-form :action="route('support.impersonation.start', [$routes->company(), $row])" :confirm="__('support.start.confirm', ['name' => $row->name])">
                                            <button type="submit" class="btn btn-secondary">{{ __('support.start.button') }}<span class="sr-only"> {{ $row->name }}</span></button>
                                        </x-confirm-form>
                                    @endif
                                </x-row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-list-footer :paginator="$users" :label="trans_choice('settings.users.count', $users->total(), ['count' => $users->total()])" />
        @endif
    </section>
</x-layouts.settings>

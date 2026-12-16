<x-layouts.settings :routes="$routes" :title="__('settings.roles.title')">
    <x-page-header help="settings_roles" :title="__('settings.title')" :subtitle="__('settings.subtitle')">
        <x-slot:actions>
            <a href="{{ $routes->url('roles.create') }}" class="btn btn-primary">{{ __('settings.roles.new') }}</a>
        </x-slot:actions>
    </x-page-header>

    <x-settings.tabs active="roles" :routes="$routes" />

    <section class="card">
        <div class="card-header">
            <h2 class="section-title">{{ trans_choice('settings.roles.count', $roles->count(), ['count' => $roles->count()]) }}</h2>
        </div>

        <table class="rtable rtable-wide">
            <thead>
                <tr>
                    <th scope="col">{{ __('settings.roles.columns.name') }}</th>
                    <th scope="col">{{ __('settings.roles.columns.description') }}</th>
                    <th scope="col">{{ __('settings.roles.columns.users') }}</th>
                    <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($roles as $role)
                    <tr>
                        <td data-label="{{ __('settings.roles.columns.name') }}" class="cell-main">
                            <span class="flex flex-wrap items-center gap-2">
                                <a href="{{ $routes->url('roles.edit', $role) }}" class="link link-touch">{{ $role->name }}</a>
                                @if ($role->isSystemAdmin())
                                    <span class="badge badge-brand">{{ __('settings.roles.system') }}</span>
                                @endif
                            </span>
                        </td>
                        <td data-label="{{ __('settings.roles.columns.description') }}">{{ $role->description ?: __('app.common.none') }}</td>
                        <td data-label="{{ __('settings.roles.columns.users') }}" class="tabular-nums">{{ $role->users_count }}</td>
                        <td class="cell-actions">
                            @if ($role->isSystemAdmin())
                                <x-row-actions :edit-url="$routes->url('roles.edit', $role)" :edit-label="__('app.actions.view')" :name="$role->name" />
                            @else
                                <x-row-actions :edit-url="$routes->url('roles.edit', $role)" :delete-url="$routes->url('roles.destroy', $role)" :confirm="__('settings.roles.confirm_delete', ['name' => $role->name])" :name="$role->name" />
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <x-empty-state :title="__('settings.roles.empty_title')" :text="__('settings.roles.empty_text')" />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.settings>

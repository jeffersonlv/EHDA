<x-layouts.settings :routes="$routes" :title="__('settings.permissions.title', ['name' => $target->name])">
    <x-page-header help="settings_users_permissions" :title="__('settings.permissions.title', ['name' => $target->name])" :subtitle="$readOnly ? __('settings.permissions.admin_ignores') : __('settings.permissions.subtitle')" />

    <x-settings.tabs active="users" :routes="$routes" />

    <section class="card">
        <dl class="card-body grid gap-4 sm:grid-cols-3">
            <div class="min-w-0">
                <dt class="field-label">{{ __('settings.permissions.user') }}</dt>
                <dd class="mt-1 text-sm">{{ $target->name }}<span class="block break-all text-xs text-ink-muted">{{ $target->email }}</span></dd>
            </div>
            <div class="min-w-0">
                <dt class="field-label">{{ __('settings.permissions.role') }}</dt>
                <dd class="mt-1 text-sm">{{ $target->role->name }}</dd>
            </div>
            <div class="min-w-0">
                <dt class="field-label">{{ __('settings.permissions.overrides') }}</dt>
                <dd class="mt-1 text-sm tabular-nums">{{ $overridesCount === 0 ? __('settings.users.overrides_none') : trans_choice('settings.users.overrides_count', $overridesCount, ['count' => $overridesCount]) }}</dd>
            </div>
        </dl>
    </section>

    @if ($readOnly)
        <p class="alert alert-warn" role="status">{{ __('settings.permissions.admin_ignores') }}</p>
        <div class="flex justify-end">
            <a href="{{ $routes->url('users.index') }}" class="btn btn-secondary max-sm:w-full">{{ __('settings.permissions.back') }}</a>
        </div>
    @else
        <form method="POST" action="{{ $routes->url('users.permissions.update', $target) }}" class="flex flex-col gap-5" novalidate>
            @csrf
            @method('PUT')

            <section class="card">
                <div class="card-header">
                    <p class="text-sm text-ink-muted">{{ __('settings.permissions.legend') }}</p>
                </div>
                <x-settings.override-matrix :rows="$rows" />
            </section>

            <x-form-actions>
                <a href="{{ $routes->url('users.index') }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('settings.permissions.save') }}</button>
            </x-form-actions>
        </form>
    @endif
</x-layouts.settings>

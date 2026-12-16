@php
    $editing = $role->exists;
    $title = ! $editing ? __('settings.roles.new_title') : ($readOnly ? __('settings.roles.view_title', ['name' => $role->name]) : __('settings.roles.edit_title', ['name' => $role->name]));
@endphp
<x-layouts.settings :routes="$routes" :title="$title">
    <x-page-header help="settings_roles_form" :title="$title" :subtitle="$readOnly ? __('settings.roles.admin_read_only') : __('app.common.required_hint')" />

    <x-settings.tabs active="roles" :routes="$routes" />

    <form method="POST" action="{{ $editing ? $routes->url('roles.update', $role) : $routes->url('roles.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" :label="__('settings.roles.fields.name')" :value="old('name', $role->name)" required maxlength="80" :disabled="$readOnly" />
                <x-form.input name="description" :label="__('settings.roles.fields.description')" :value="old('description', $role->description)" maxlength="255" :disabled="$readOnly" />
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="section-title">{{ __('settings.roles.matrix.title') }}</h2>
                    <p class="text-sm text-ink-muted">{{ $readOnly ? __('settings.roles.admin_read_only') : __('settings.roles.matrix.subtitle') }}</p>
                </div>
            </div>
            <x-settings.permission-matrix :matrix="$matrix" :read-only="$readOnly" />
            <div class="border-t border-line px-4 py-3 text-xs text-ink-muted sm:px-5">
                <p>{{ __('settings.roles.matrix.rule_view') }} {{ __('settings.roles.matrix.rule_financials') }}</p>
                @if ($editing)
                    <p class="mt-1">{{ __('settings.roles.users_with_role') }}: <strong class="tabular-nums">{{ $usersCount }}</strong></p>
                @endif
            </div>
        </section>

        <x-form-actions>
            <a href="{{ $routes->url('roles.index') }}" class="btn btn-secondary">{{ $readOnly ? __('app.actions.back') : __('app.actions.cancel') }}</a>
            @unless ($readOnly)
                <button type="submit" class="btn btn-primary">{{ __('settings.roles.save') }}</button>
            @endunless
        </x-form-actions>
    </form>
</x-layouts.settings>

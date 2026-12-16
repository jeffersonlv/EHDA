@php
    $editing = $target->exists;
    $title = $editing ? __('settings.users.edit_title') : __('settings.users.new_title');
    $currentRole = old('role', $target->role?->uuid);
@endphp
<x-layouts.settings :routes="$routes" :title="$title">
    <x-page-header help="settings_users_form" :title="$title" :subtitle="$editing ? $target->name : __('app.common.required_hint')" />

    <x-settings.tabs active="users" :routes="$routes" />

    <form method="POST" action="{{ $editing ? $routes->url('users.update', $target) : $routes->url('users.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" :label="__('settings.users.fields.name')" :value="old('name', $target->name)" required maxlength="120" autocomplete="off" />
                @if ($editing)
                    <div class="min-w-0">
                        <p class="field-label">{{ __('settings.users.fields.email') }}</p>
                        <p class="mt-1.5 break-all text-sm">{{ $target->email }}</p>
                        <p class="field-hint">{{ __('settings.users.email_locked') }}</p>
                    </div>
                @else
                    <x-form.input name="email" type="email" :label="__('settings.users.fields.email')" :value="old('email')" required maxlength="190" autocomplete="off" :hint="__('settings.users.email_hint')" />
                @endif

                <div class="min-w-0">
                    <x-form.input name="phone" type="tel" :label="__('phones.phone')" :value="old('phone', $target->phone)" maxlength="20" autocomplete="off" />
                    <label class="mt-2 inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                        <input type="checkbox" name="phone_is_whatsapp" value="1" class="checkbox" @checked(old('phone_is_whatsapp', $target->phone_is_whatsapp))>
                        <span>{{ __('phones.is_whatsapp') }}</span>
                    </label>
                </div>

                @if ($onlyAdmin || $isSelf)
                    <div class="span-full min-w-0">
                        <input type="hidden" name="role" value="{{ $currentRole }}">
                        <x-form.select name="role" :label="__('settings.users.fields.role')" disabled :options="$roles->pluck('name', 'uuid')->all()" :value="$currentRole"
                                                        :hint="$onlyAdmin ? __('settings.users.last_admin', ['name' => $target->name]) : __('settings.users.cannot_change_own_role')" />
                    </div>
                @else
                    <x-form.select name="role" class="span-full" :label="__('settings.users.fields.role')" required :options="$roles->pluck('name', 'uuid')->all()" :value="$currentRole" :placeholder="__('settings.users.fields.role')" />
                @endif
            </div>
        </section>

        @if ($editing && $overridesCount > 0 && ! $isSelf)
            <p class="alert alert-warn" role="note">{{ trans_choice('settings.users.role_change_warning', $overridesCount, ['count' => $overridesCount]) }}</p>
        @endif

        <x-form-actions>
            <a href="{{ $routes->url('users.index') }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? __('settings.users.save') : __('settings.users.create_save') }}</button>
        </x-form-actions>
    </form>
</x-layouts.settings>

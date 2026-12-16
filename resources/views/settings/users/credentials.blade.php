<x-layouts.settings :routes="$routes" :title="__('settings.credentials.created_title')">
    <x-page-header help="settings_users_credentials" :title="__('settings.credentials.created_title')" :subtitle="__('settings.credentials.subtitle')" />

    <x-settings.credential-box :credential="$credential" />

    <div class="flex justify-end">
        <a href="{{ $credential['back'] }}" class="btn btn-primary max-sm:w-full">{{ __('settings.credentials.back') }}</a>
    </div>
</x-layouts.settings>

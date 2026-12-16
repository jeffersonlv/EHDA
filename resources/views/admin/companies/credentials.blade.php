<x-layouts.admin :title="__('admin.companies.created_title')">
    <x-page-header help="admin_company_credentials" :title="__('admin.companies.created_title')" :subtitle="__('settings.credentials.subtitle')" />

    <x-settings.credential-box :credential="$credential" />

    <div class="flex justify-end">
        <a href="{{ $credential['back'] }}" class="btn btn-primary max-sm:w-full">{{ __('settings.credentials.back') }}</a>
    </div>
</x-layouts.admin>

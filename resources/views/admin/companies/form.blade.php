@php
    $editing = $company->exists;
    $title = $editing ? __('admin.companies.edit_title') : __('admin.companies.new_title');
@endphp
<x-layouts.admin :title="$title">
    <x-page-header :title="$title" :subtitle="$editing ? $company->name : __('app.common.required_hint')" />

    <form method="POST" action="{{ $editing ? route('admin.companies.update', $company) : route('admin.companies.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" :label="__('admin.companies.fields.name')" :value="old('name', $company->name)" required maxlength="120" />
                <x-form.input name="legal_name" :label="__('admin.companies.fields.legal_name')" :value="old('legal_name', $company->legal_name)" required maxlength="190" />
                @if ($editing)
                    <div class="span-full min-w-0">
                        <p class="field-label">{{ __('admin.companies.fields.cnpj') }}</p>
                        <p class="mt-1.5 text-sm tabular-nums">{{ $company->formattedCnpj() }}</p>
                        <p class="field-hint">{{ __('admin.companies.cnpj_locked') }}</p>
                    </div>
                @else
                    <x-form.input name="cnpj" class="span-full" :label="__('admin.companies.fields.cnpj')" :value="old('cnpj')" required maxlength="20" autocomplete="off" />
                    <x-form.input name="admin_name" :label="__('admin.companies.fields.admin_name')" :value="old('admin_name')" required maxlength="120" autocomplete="off" />
                    <x-form.input name="admin_email" type="email" :label="__('admin.companies.fields.admin_email')" :value="old('admin_email')" required maxlength="190" autocomplete="off" :hint="__('admin.companies.admin_hint')" />
                @endif
            </div>
        </section>

        <x-form-actions>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? __('admin.companies.save') : __('admin.companies.create_save') }}</button>
        </x-form-actions>
    </form>
</x-layouts.admin>

@php
    $editing = $publicBody->exists;
    $title = ! $editing ? __('public_bodies.new_title') : ($canSave ? __('public_bodies.edit_title') : __('public_bodies.view_title'));
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :subtitle="$editing ? $publicBody->name : __('app.common.required_hint')" />

    @if (! $canSave)
        <p class="alert alert-warn" role="status">{{ __('app.common.read_only') }}</p>
    @endif

    <form method="POST" action="{{ $editing ? route('public-bodies.update', $publicBody) : route('public-bodies.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" class="span-full" :label="__('public_bodies.fields.name_label')" :value="old('name', $publicBody->name)" required maxlength="190" :disabled="! $canSave" />
                <x-form.input name="buying_unit" :label="__('public_bodies.fields.buying_unit')" :value="old('buying_unit', $publicBody->buying_unit)" required maxlength="190" :disabled="! $canSave" />
                <x-form.input name="uasg" :label="__('public_bodies.fields.uasg')" :value="old('uasg', $publicBody->uasg)" required inputmode="numeric" maxlength="6" pattern="[0-9]{6}" autocomplete="off" :disabled="! $canSave" :hint="__('public_bodies.help_uasg')" />
            </div>
        </section>

        <x-form-actions>
            <a href="{{ route('public-bodies.index') }}" class="btn btn-secondary">{{ $canSave ? __('app.actions.cancel') : __('app.actions.back') }}</a>
            @if ($canSave)
                <button type="submit" class="btn btn-primary">{{ __('public_bodies.save') }}</button>
            @endif
        </x-form-actions>
    </form>
</x-layouts.app>

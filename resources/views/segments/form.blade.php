@php
    $editing = $segment->exists;
    $title = ! $editing ? __('products.segments.new_title') : ($canSave ? __('products.segments.edit_title') : __('products.segments.view_title'));
@endphp
<x-layouts.app :title="$title">
    <x-page-header help="segments_form" :title="$title" :subtitle="$editing ? $segment->name : __('app.common.required_hint')" />

    @if (! $canSave)
        <p class="alert alert-warn" role="status">{{ __('app.common.read_only') }}</p>
    @endif

    <form method="POST" action="{{ $editing ? route('segments.update', $segment) : route('segments.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" :label="__('products.segments.name')" :value="old('name', $segment->name)" required maxlength="80" :disabled="! $canSave" />
            </div>
        </section>

        <x-form-actions>
            <a href="{{ route('products.index', $editing ? ['segment' => $segment->uuid] : []) }}" class="btn btn-secondary">{{ $canSave ? __('app.actions.cancel') : __('app.actions.back') }}</a>
            @if ($canSave)
                <button type="submit" class="btn btn-primary">{{ __('products.segments.save') }}</button>
            @endif
        </x-form-actions>
    </form>
</x-layouts.app>

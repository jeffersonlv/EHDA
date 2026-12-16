@php
    $editing = $document->exists;
    $title = ! $editing ? __('documents.new_title') : ($canSave ? __('documents.edit_title') : __('documents.view_title'));
@endphp
<x-layouts.app :title="$title">
    <x-page-header help="documents_form" :title="$title" :subtitle="$editing ? $document->name : __('app.common.required_hint')" />

    @if (! $canSave)
        <p class="alert alert-warn" role="status">{{ __('app.common.read_only') }}</p>
    @endif

    <form method="POST" action="{{ $editing ? route('documents.update', $document) : route('documents.store') }}" enctype="multipart/form-data" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" class="span-full" :label="__('documents.fields.name_label')" :value="old('name', $document->name)" required maxlength="190" :disabled="! $canSave" />
                <x-form.select name="type" :label="__('documents.fields.type')" required :disabled="! $canSave"
                    :options="collect($types)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()"
                    :value="old('type', $document->type?->value)" :placeholder="__('documents.fields.type')" />
                <x-form.input name="valid_until" type="date" :label="__('documents.fields.valid_until')" :value="old('valid_until', $document->valid_until?->format('Y-m-d'))" min="2000-01-01" max="2099-12-31" :hint="__('documents.fields.valid_until_hint')" :disabled="! $canSave" />

                <div class="span-full min-w-0" id="file">
                    @if ($editing)
                        <p class="field-label">{{ __('documents.current_file') }}</p>
                        <p class="mt-1.5 text-sm">
                            <a href="{{ route('documents.download', $document) }}" class="link link-touch break-all">{{ $document->original_name }}</a>
                            <span class="text-ink-muted">· {{ number_format($document->size / 1024, 0, ',', '.') }} KB</span>
                        </p>
                    @endif
                    @if ($canSave)
                        <div @class(['mt-4' => $editing])>
                            <x-form.input name="file" type="file" :label="$editing ? __('documents.replace_file') : __('documents.fields.file_label')" :required="! $editing" accept="application/pdf,.pdf"
                                :hint="$editing ? __('documents.fields.file_replace_hint') : __('documents.fields.file_hint')" class="[&_input]:py-2.5" />
                        </div>
                    @endif
                </div>
            </div>
        </section>

        <x-form-actions>
            <a href="{{ route('documents.index') }}" class="btn btn-secondary">{{ $canSave ? __('app.actions.cancel') : __('app.actions.back') }}</a>
            @if ($canSave)
                <button type="submit" class="btn btn-primary">{{ __('documents.save') }}</button>
            @endif
        </x-form-actions>
    </form>

    @if ($editing)
        @canModule(\App\Enums\Module::Documents, 'delete')
            <x-confirm-form :action="route('documents.destroy', $document)" method="DELETE" :confirm="__('documents.confirm_delete', ['name' => $document->name])" class="flex justify-end">
                <button type="submit" class="btn btn-secondary text-danger-fg max-sm:w-full">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $document->name }}</span></button>
            </x-confirm-form>
        @endcanModule
    @endif
</x-layouts.app>

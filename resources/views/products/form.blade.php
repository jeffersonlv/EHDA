@php
    use App\Enums\Module;
    $editing = $product->exists;
    $title = ! $editing ? __('products.new_title') : ($canSave ? __('products.edit_title') : __('products.view_title'));
    $typeValue = old('type', $product->type?->value);
    $linkedUuids = old('supplier_uuids', $editing ? $product->suppliers->pluck('uuid')->all() : []);
    $linked = $suppliers->whereIn('uuid', $linkedUuids)->sortBy('name');
@endphp
<x-layouts.app :title="$title">
    <x-page-header help="products_form" :title="$title" :subtitle="$editing ? $product->name : __('app.common.required_hint')" />

    @if (! $canSave)
        <p class="alert alert-warn" role="status">{{ __('app.common.read_only') }}</p>
    @endif

    <form method="POST" action="{{ $editing ? route('products.update', $product) : route('products.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" class="span-full" :label="__('products.fields.name')" :value="old('name', $product->name)" required maxlength="190" :disabled="! $canSave" />

                <fieldset class="min-w-0">
                    <legend class="field-label">{{ __('products.fields.type') }} <span class="field-required" aria-hidden="true">*</span></legend>
                    <div class="mt-1.5 flex flex-wrap gap-x-5 gap-y-1">
                        @foreach ($types as $type)
                            <label class="inline-flex min-h-touch items-center gap-2 text-sm lg:min-h-[2.5rem]">
                                <input type="radio" name="type" value="{{ $type->value }}" class="checkbox rounded-full" @checked($typeValue === $type->value) @disabled(! $canSave) required>
                                {{ $type->label() }}
                            </label>
                        @endforeach
                    </div>
                    <x-input-error name="type" />
                </fieldset>

                <x-form.select name="segment" :label="__('products.fields.segment')" required :disabled="! $canSave"
                    :options="$segments->pluck('name', 'uuid')->all()" :value="old('segment', $segmentUuid)" :placeholder="__('products.segments.title')" />

                <x-form.input name="unit" :label="__('products.fields.unit')" :value="old('unit', $product->unit)" maxlength="30" :placeholder="__('products.fields.unit_placeholder')" :disabled="! $canSave" />
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="section-title">{{ __('products.fields.reference') }}</h2>
                    <p class="text-sm text-ink-muted">{{ __('products.fields.reference_hint') }}</p>
                </div>
            </div>
            <div class="card-body grid grid-cols-1 gap-4 sm:gap-5">
                <x-form.textarea name="description" :label="__('products.fields.description')" :value="old('description', $product->description)" maxlength="5000" rows="4" :disabled="! $canSave" />
                <x-form.textarea name="specification" :label="__('products.fields.specification')" :value="old('specification', $product->specification)" maxlength="20000" rows="6" :disabled="! $canSave" />
            </div>
        </section>

        @if ($canSeeSuppliers)
            <section class="card" x-data="linkPicker">
                <div class="card-header">
                    <h2 class="section-title">{{ __('products.fields.linked_suppliers') }}</h2>
                </div>
                <div class="card-body flex flex-col gap-4">
                    @if ($canSave)
                        <input type="hidden" name="suppliers_sync" value="1">
                    @endif
                    <ul x-ref="list" class="flex flex-wrap gap-2" aria-live="polite">
                        @foreach ($linked as $supplier)
                            <li data-item data-uuid="{{ $supplier->uuid }}" class="chip py-1">
                                <span>{{ $supplier->name }}</span>
                                @if ($canSave)
                                    <input type="hidden" name="supplier_uuids[]" value="{{ $supplier->uuid }}">
                                    <button type="button" x-on:click="remove" class="-my-2 -mr-1.5 grid h-11 w-11 place-items-center rounded-full text-ink-muted hover:text-danger-fg lg:h-8 lg:w-8"
                                            aria-label="{{ __('app.actions.remove') }} {{ $supplier->name }}">
                                        <x-icon name="close" :size="14" />
                                    </button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <p x-show="empty" @if ($linked->isNotEmpty()) hidden @endif class="text-sm text-ink-muted">{{ __('products.fields.no_linked_suppliers') }}</p>
                    <x-input-error name="supplier_uuids" />
                    @error('supplier_uuids.*')
                        <p class="field-error">{{ $message }}</p>
                    @enderror

                    @if ($canSave)
                        <template x-ref="template">
                            <li data-item class="chip py-1">
                                <span data-field="name"></span>
                                <input type="hidden" name="supplier_uuids[]" value="">
                                <button type="button" x-on:click="remove" data-remove-label="{{ __('app.actions.remove') }} :name" class="-my-2 -mr-1.5 grid h-11 w-11 place-items-center rounded-full text-ink-muted hover:text-danger-fg lg:h-8 lg:w-8">
                                    <x-icon name="close" :size="14" />
                                </button>
                            </li>
                        </template>
                        <div class="flex flex-wrap items-end gap-3">
                            <div class="min-w-[12rem] flex-1">
                                <label for="supplier-picker" class="field-label">{{ __('products.fields.link_supplier') }}</label>
                                <select x-picker id="supplier-picker" x-ref="select" class="input">
                                    <option value="">{{ __('products.fields.select_supplier') }}</option>
                                    @foreach ($suppliers as $supplier)
                                        <option value="{{ $supplier->uuid }}" data-name="{{ $supplier->name }}" @disabled(in_array($supplier->uuid, $linkedUuids, true))>{{ $supplier->name }}@if ($supplier->cnpj) · {{ $supplier->formattedCnpj() }}@endif</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="button" x-on:click="add" class="btn btn-secondary max-sm:w-full">{{ __('app.actions.add') }}</button>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        <x-form-actions>
            <a href="{{ route('products.index', $segmentUuid ? ['segment' => $segmentUuid] : []) }}" class="btn btn-secondary">{{ $canSave ? __('app.actions.cancel') : __('app.actions.back') }}</a>
            @if ($canSave)
                <button type="submit" class="btn btn-primary">{{ __('products.save') }}</button>
            @endif
        </x-form-actions>
    </form>

    @if ($editing)
        @canModule(Module::Products, 'delete')
            <x-confirm-form :action="route('products.destroy', $product)" method="DELETE" :confirm="__('products.confirm_delete', ['name' => $product->name])" class="flex justify-end">
                <button type="submit" class="btn btn-secondary text-danger-fg max-sm:w-full">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $product->name }}</span></button>
            </x-confirm-form>
        @endcanModule
    @endif
    @isset($kanbanCards)
        @include('kanban._linked-cards')
    @endisset
</x-layouts.app>

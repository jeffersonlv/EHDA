@php
    use App\Enums\Module;
    $editing = $supplier->exists;
    $title = $editing ? $supplier->name : __('suppliers.new_title');

    // Contatos: do old() (reindexados na ordem do envio, como o Form Request) ou do banco.
    $oldContacts = old('contacts');
    if (is_array($oldContacts)) {
        $oldPrimary = old('primary_contact');
        $contacts = [];
        $primaryIndex = null;
        foreach ($oldContacts as $key => $row) {
            if ((string) $key === (string) $oldPrimary) {
                $primaryIndex = count($contacts);
            }
            $contacts[] = is_array($row) ? $row : [];
        }
    } elseif (old('contacts_sync') !== null) {
        $contacts = [];
        $primaryIndex = null;
    } else {
        $contacts = $supplier->contacts->map(fn ($c) => ['uuid' => $c->uuid, 'name' => $c->name, 'phone' => $c->phone, 'mobile' => $c->mobile, 'mobile_is_whatsapp' => $c->mobile_is_whatsapp, 'email' => $c->email, 'is_primary' => $c->is_primary])->all();
        $primaryIndex = collect($contacts)->search(fn ($c) => $c['is_primary']);
        $primaryIndex = $primaryIndex === false ? null : $primaryIndex;
    }
    $primaryIndex ??= $contacts === [] ? null : 0;

    $linkedUuids = old('product_uuids', $supplier->products->pluck('uuid')->all());
    $linkedProducts = $canSeeProducts && is_array(old('product_uuids'))
        ? $availableProducts->whereIn('uuid', $linkedUuids)->values()
        : $supplier->products;
    $segmentNames = $linkedProducts->pluck('segment')->filter()->unique('id')->sortBy('name')->pluck('name');
@endphp
<x-layouts.app :title="$title">
    <nav aria-label="{{ __('suppliers.title') }}" class="-mb-3 min-w-0 text-sm text-ink-muted [overflow-wrap:anywhere]">
        <a href="{{ route('suppliers.index') }}" class="link link-touch">{{ __('suppliers.title') }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $title }}</span>
    </nav>

    <x-page-header :title="$title" :subtitle="$editing
        ? __('suppliers.registered_at', ['date' => $supplier->created_at->timezone(auth()->user()->company->timezone())->format(__('app.formats.date'))])
        : __('app.common.required_hint')">
        @if ($canSave)
            <x-slot:actions>
                <button type="submit" form="supplier-form" class="btn btn-primary max-lg:hidden">{{ $editing ? __('suppliers.save') : __('suppliers.save_new') }}</button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($editing && ! $supplier->active)
        <p class="alert alert-warn" role="status">{{ __('suppliers.fields.active_hint') }}</p>
    @endif
    @if (! $canSave)
        <p class="alert alert-warn" role="status">{{ __('suppliers.read_only') }}</p>
    @endif

    <form id="supplier-form" method="POST" action="{{ $editing ? route('suppliers.update', $supplier) : route('suppliers.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-header"><h2 class="section-title">{{ __('suppliers.sections.company') }}</h2></div>
            <div class="card-body form-grid">
                <x-form.input name="name" :label="__('suppliers.fields.name')" :value="old('name', $supplier->name)" required maxlength="120" :disabled="! $canSave" />
                <x-form.input name="cnpj" :label="__('suppliers.fields.cnpj')" :value="old('cnpj', $editing ? $supplier->formattedCnpj() : null)" required maxlength="18" autocomplete="off" :hint="__('suppliers.fields.cnpj_hint')" :disabled="! $canSave" />
                <x-form.input name="legal_name" class="span-full" :label="__('suppliers.fields.legal_name')" :value="old('legal_name', $supplier->legal_name)" required maxlength="190" :disabled="! $canSave" />
                @if ($editing)
                    <div class="span-full">
                        <input type="hidden" name="active" value="0" @disabled(! $canSave)>
                        <label class="inline-flex min-h-touch items-center gap-2 text-sm font-semibold lg:min-h-[2.5rem]">
                            <input type="checkbox" name="active" value="1" class="checkbox" @checked(old('active', $supplier->active)) @disabled(! $canSave) aria-describedby="active-hint">
                            {{ __('suppliers.fields.active') }}
                        </label>
                        <p id="active-hint" class="field-hint">{{ __('suppliers.fields.active_hint') }}</p>
                    </div>
                @endif
            </div>
        </section>

        <section class="card" x-data="contactList" data-next="{{ count($contacts) }}">
            <div class="card-header">
                <h2 class="section-title">{{ __('suppliers.sections.contacts', ['count' => count($contacts)]) }}</h2>
            </div>
            <div class="card-body flex flex-col gap-4">
                @if ($canSave)
                    <input type="hidden" name="contacts_sync" value="1">
                @endif
                <x-input-error name="contacts" />
                <x-input-error name="primary_contact" />
                <ul x-ref="list" class="flex flex-col gap-4">
                    @foreach ($contacts as $i => $contact)
                        @include('suppliers._contact', ['index' => $i, 'contact' => $contact, 'primary' => $i === $primaryIndex, 'canSave' => $canSave])
                    @endforeach
                </ul>
                <p x-show="empty" @if ($contacts !== []) hidden @endif class="text-sm text-ink-muted">{{ __('suppliers.contacts.empty') }}</p>

                @if ($canSave)
                    <template x-ref="template">
                        @include('suppliers._contact', ['index' => '__INDEX__', 'contact' => [], 'primary' => false, 'canSave' => true])
                    </template>
                    <button type="button" x-on:click="add" class="btn btn-secondary w-full border-dashed">+ {{ __('suppliers.contacts.add') }}</button>
                @endif
                <p class="field-hint">{{ __('suppliers.contacts.help') }}</p>
            </div>
        </section>

        @if ($canSeeProducts)
            <section class="card" x-data="linkPicker">
                <div class="card-header">
                    <h2 class="section-title">{{ __('suppliers.sections.products', ['count' => $linkedProducts->count()]) }}</h2>
                </div>
                <div class="card-body flex flex-col gap-4">
                    <div>
                        <p class="field-label">{{ __('suppliers.products.segments') }}</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            @forelse ($segmentNames as $segmentName)
                                <span class="chip">{{ $segmentName }}</span>
                            @empty
                                <span class="text-sm text-ink-muted">{{ __('suppliers.products.no_segments') }}</span>
                            @endforelse
                        </div>
                        <p class="field-hint">{{ __('suppliers.products.segments_hint') }}</p>
                    </div>

                    @if ($canSave)
                        <input type="hidden" name="products_sync" value="1">
                    @endif
                    <table class="rtable rounded-md border border-line">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('suppliers.products.product') }}</th>
                                <th scope="col">{{ __('suppliers.products.segment') }}</th>
                                <th scope="col">{{ __('suppliers.products.type') }}</th>
                                @if ($canSave)
                                    <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody x-ref="list">
                            @foreach ($linkedProducts as $product)
                                <tr data-item data-uuid="{{ $product->uuid }}">
                                    <td data-label="{{ __('suppliers.products.product') }}"><a href="{{ route('products.edit', $product) }}" class="link link-touch">{{ $product->name }}</a></td>
                                    <td data-label="{{ __('suppliers.products.segment') }}">{{ $product->segment?->name }}</td>
                                    <td data-label="{{ __('suppliers.products.type') }}">{{ $product->type->label() }}</td>
                                    @if ($canSave)
                                        <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                            <input type="hidden" name="product_uuids[]" value="{{ $product->uuid }}">
                                            <button type="button" x-on:click="remove" class="btn btn-secondary text-danger-fg">{{ __('app.actions.remove') }}<span class="sr-only"> {{ $product->name }}</span></button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p x-show="empty" @if ($linkedProducts->isNotEmpty()) hidden @endif class="text-sm text-ink-muted">{{ __('suppliers.products.empty') }}</p>
                    @error('product_uuids.*')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                    <x-input-error name="product_uuids" />

                    @if ($canSave)
                        <template x-ref="template">
                            <tr data-item>
                                <td data-label="{{ __('suppliers.products.product') }}" data-field="name"></td>
                                <td data-label="{{ __('suppliers.products.segment') }}" data-field="segment"></td>
                                <td data-label="{{ __('suppliers.products.type') }}" data-field="type"></td>
                                <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                    <input type="hidden" name="product_uuids[]" value="">
                                    <button type="button" x-on:click="remove" class="btn btn-secondary text-danger-fg">{{ __('app.actions.remove') }}</button>
                                </td>
                            </tr>
                        </template>
                        <div class="flex flex-wrap items-end gap-3">
                            <div class="min-w-[12rem] flex-1">
                                <label for="product-picker" class="field-label">{{ __('suppliers.products.link') }}</label>
                                <select x-picker id="product-picker" x-ref="select" class="input">
                                    <option value="">{{ __('suppliers.products.select') }}</option>
                                    @foreach ($availableProducts as $product)
                                        <option value="{{ $product->uuid }}" data-name="{{ $product->name }}" data-segment="{{ $product->segment->name }}" data-type="{{ $product->type->label() }}"
                                                @disabled(in_array($product->uuid, $linkedUuids, true))>{{ $product->name }} · {{ $product->segment->name }}</option>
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
            <a href="{{ route('suppliers.index') }}" class="btn btn-secondary">{{ $canSave ? __('app.actions.cancel') : __('app.actions.back') }}</a>
            @if ($canSave)
                <button type="submit" class="btn btn-primary">{{ $editing ? __('suppliers.save') : __('suppliers.save_new') }}</button>
            @endif
        </x-form-actions>
    </form>

    @if ($editing)
        @canModule(Module::Suppliers, 'delete')
            <x-confirm-form :action="route('suppliers.destroy', $supplier)" method="DELETE" :confirm="__('suppliers.confirm_delete', ['name' => $supplier->name])" class="flex justify-end">
                <button type="submit" class="btn btn-secondary text-danger-fg max-sm:w-full">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $supplier->name }}</span></button>
            </x-confirm-form>
        @endcanModule
    @endif
</x-layouts.app>

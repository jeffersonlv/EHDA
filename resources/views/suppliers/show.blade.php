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

    <x-page-header help="suppliers_show" :title="$title" :subtitle="$editing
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
                <x-form.input name="cnpj" :label="__('suppliers.fields.cnpj')" :value="old('cnpj', $editing ? $supplier->formattedCnpj() : null)" maxlength="18" autocomplete="off" :hint="__('suppliers.fields.cnpj_hint')" :disabled="! $canSave" />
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

    </form>

    @if ($editing)
        <section id="catalogo" class="card mt-5">
            <div class="card-header"><h2 class="section-title">{{ __('suppliers.catalog.title', ['count' => $supplier->catalogItems->count()]) }}</h2></div>
            <div class="card-body flex flex-col gap-5">
                <p class="field-hint">{{ __('suppliers.catalog.help') }}</p>

                @if ($supplier->catalogItems->isEmpty())
                    <p class="text-sm text-ink-muted">{{ __('suppliers.catalog.empty') }}</p>
                @else
                    <ul class="flex flex-col divide-y divide-line">
                        @foreach ($supplier->catalogItems as $item)
                            <li class="flex flex-col gap-3 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    @if ($item->isFile())
                                        <span class="break-words font-medium">{{ $item->displayName() }}</span>
                                    @else
                                        <a href="{{ $item->url }}" target="_blank" rel="noopener noreferrer nofollow" class="link link-touch break-all">{{ $item->displayName() }}</a>
                                    @endif
                                    <span class="chip ml-2">{{ $item->isFile() ? __('suppliers.catalog.kind.file') : __('suppliers.catalog.kind.link') }}</span>
                                    @if ($item->description)
                                        <p class="text-sm text-ink-muted">{{ $item->description }}</p>
                                    @endif
                                    <p class="text-sm text-ink-muted">{{ $item->addedLabel(auth()->user()->company) }}</p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                                    @if ($item->isFile())
                                        @if ($item->canPreview())
                                            <a href="{{ route('suppliers.catalog.view', [$supplier, $item]) }}" target="_blank" rel="noopener" class="btn btn-secondary" title="{{ __('suppliers.catalog.open_hint') }}">{{ __('suppliers.catalog.open') }}<span class="sr-only"> {{ $item->displayName() }}</span></a>
                                        @endif
                                        <a href="{{ route('suppliers.catalog.download', [$supplier, $item]) }}" class="btn btn-secondary">{{ __('suppliers.catalog.download') }}<span class="sr-only"> {{ $item->displayName() }}</span></a>
                                    @endif
                                    @if ($canSave)
                                        <x-confirm-form :action="route('suppliers.catalog.destroy', [$supplier, $item])" method="DELETE" :confirm="__('suppliers.catalog.confirm_delete', ['name' => $item->displayName()])">
                                            <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('app.actions.remove') }}<span class="sr-only"> {{ $item->displayName() }}</span></button>
                                        </x-confirm-form>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($canSave)
                    @php $kind = old('catalog_kind', 'file'); @endphp
                    <form method="POST" action="{{ route('suppliers.catalog.store', $supplier) }}" enctype="multipart/form-data" class="flex flex-col gap-4 rounded-md border border-line p-4 sm:p-5" novalidate>
                        @csrf
                        <fieldset class="flex flex-col gap-4">
                            <legend class="field-label">{{ __('suppliers.catalog.choose') }}</legend>

                            <div class="flex flex-wrap gap-4" x-data="catalogKind" data-kind="{{ $kind }}">
                                <label class="inline-flex min-h-touch items-center gap-2 text-sm font-semibold lg:min-h-[2.5rem]">
                                    <input type="radio" name="catalog_kind" value="file" class="mt-0.5 h-4 w-4" x-model="kind" @checked($kind === 'file')>
                                    {{ __('suppliers.catalog.kind_choice.file') }}
                                </label>
                                <label class="inline-flex min-h-touch items-center gap-2 text-sm font-semibold lg:min-h-[2.5rem]">
                                    <input type="radio" name="catalog_kind" value="link" class="mt-0.5 h-4 w-4" x-model="kind" @checked($kind === 'link')>
                                    {{ __('suppliers.catalog.kind_choice.link') }}
                                </label>

                                <div class="w-full" x-show="isFile">
                                    <label for="catalog-file" class="field-label">{{ __('suppliers.catalog.fields.file') }}</label>
                                    <input type="file" id="catalog-file" name="catalog_file" class="input" accept=".pdf,.png,.jpg,.jpeg,.txt,.doc,.docx,.xls,.xlsx" aria-describedby="catalog-file-hint" @error('catalog_file') aria-invalid="true" @enderror>
                                    <p id="catalog-file-hint" class="field-hint">{{ __('suppliers.catalog.fields.file_hint') }}</p>
                                    <x-input-error name="catalog_file" />
                                    <label class="mt-3 inline-flex items-start gap-2 text-sm">
                                        <input type="checkbox" name="catalog_file_consent" value="1" class="checkbox mt-0.5" @checked(old('catalog_file_consent')) @error('catalog_file_consent') aria-invalid="true" @enderror>
                                        <span>{{ __('suppliers.catalog.warnings.file_consent') }} <span class="field-required" aria-hidden="true">*</span></span>
                                    </label>
                                    <x-input-error name="catalog_file_consent" />
                                </div>

                                <div class="flex w-full flex-col gap-4" x-show="isLink">
                                    <div>
                                        <label for="catalog-url" class="field-label">{{ __('suppliers.catalog.fields.url') }}</label>
                                        <input type="url" id="catalog-url" name="catalog_url" class="input" maxlength="2048" value="{{ old('catalog_url') }}" placeholder="https://" aria-describedby="catalog-url-hint" @error('catalog_url') aria-invalid="true" @enderror>
                                        <p id="catalog-url-hint" class="field-hint">{{ __('suppliers.catalog.warnings.link') }}</p>
                                        <x-input-error name="catalog_url" />
                                    </div>
                                    <label class="inline-flex items-start gap-2 text-sm">
                                        <input type="checkbox" name="catalog_link_consent" value="1" class="checkbox mt-0.5" @checked(old('catalog_link_consent')) @error('catalog_link_consent') aria-invalid="true" @enderror>
                                        <span>{{ __('suppliers.catalog.warnings.consent') }} <span class="field-required" aria-hidden="true">*</span></span>
                                    </label>
                                    <x-input-error name="catalog_link_consent" />
                                    @if (str_starts_with(strtolower((string) old('catalog_url')), 'http://') || $errors->has('catalog_http_consent'))
                                        <div class="alert alert-warn" role="alert">
                                            <p class="font-semibold">{{ __('suppliers.catalog.warnings.http_title') }}</p>
                                            <p>{{ __('suppliers.catalog.warnings.http') }}</p>
                                            <label class="mt-2 inline-flex items-start gap-2 text-sm">
                                                <input type="checkbox" name="catalog_http_consent" value="1" class="checkbox mt-0.5" @checked(old('catalog_http_consent')) @error('catalog_http_consent') aria-invalid="true" @enderror>
                                                <span>{{ __('suppliers.catalog.warnings.http_consent') }} <span class="field-required" aria-hidden="true">*</span></span>
                                            </label>
                                            <x-input-error name="catalog_http_consent" />
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </fieldset>

                        <div class="form-grid">
                            <div>
                                <label for="catalog-name" class="field-label">{{ __('suppliers.catalog.fields.name') }}</label>
                                <input type="text" id="catalog-name" name="catalog_name" class="input" maxlength="190" value="{{ old('catalog_name') }}" aria-describedby="catalog-name-hint" @error('catalog_name') aria-invalid="true" @enderror>
                                <p id="catalog-name-hint" class="field-hint">{{ __('suppliers.catalog.fields.name_hint') }}</p>
                                <x-input-error name="catalog_name" />
                            </div>
                            <div>
                                <label for="catalog-description" class="field-label">{{ __('suppliers.catalog.fields.description') }}</label>
                                <input type="text" id="catalog-description" name="catalog_description" class="input" maxlength="500" value="{{ old('catalog_description') }}" @error('catalog_description') aria-invalid="true" @enderror>
                                <x-input-error name="catalog_description" />
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('suppliers.catalog.add') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        </section>
    @endif

    <x-form-actions>
        <a href="{{ route('suppliers.index') }}" class="btn btn-secondary">{{ $canSave ? __('app.actions.cancel') : __('app.actions.back') }}</a>
        @if ($canSave)
            <button type="submit" form="supplier-form" class="btn btn-primary">{{ $editing ? __('suppliers.save') : __('suppliers.save_new') }}</button>
        @endif
    </x-form-actions>

    @if ($editing)
        @canModule(Module::Suppliers, 'delete')
            <x-confirm-form :action="route('suppliers.destroy', $supplier)" method="DELETE" :confirm="__('suppliers.confirm_delete', ['name' => $supplier->name])" class="flex justify-end">
                <button type="submit" class="btn btn-secondary text-danger-fg max-sm:w-full">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $supplier->name }}</span></button>
            </x-confirm-form>
        @endcanModule
    @endif
</x-layouts.app>

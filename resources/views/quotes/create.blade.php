@php
    $errorCount = $errors->count();
    $selected = collect(old('suppliers', $preselected ? [$preselected] : []))->filter(fn ($v) => is_string($v))->all();
    $itemOptions = $items->mapWithKeys(fn ($i) => [$i->uuid => __('quotes.tender_item_option', ['tender' => $i->tender->number, 'item' => $i->number, 'quantity' => $i->formattedQuantity(), 'unit' => $i->unit])])->all();
    $chosenItem = old('tender_item', $item?->uuid);
    $unitDefault = old('unit', $item?->unit ?? $product?->unit);
    $quantityDefault = old('reference_quantity', $item ? \App\Support\Money::inputTrim((string) $item->quantity) : null);
    $unitSource = $item?->unit ?? $product?->unit;
@endphp
<x-layouts.app :title="__('quotes.new_title')">
    <nav aria-label="{{ __('quotes.title') }}" class="-mb-3 text-sm text-ink-muted">
        <a href="{{ route('quotes.index') }}" class="link link-touch">{{ __('quotes.title') }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ __('quotes.new_title') }}</span>
    </nav>

    <x-page-header help="quotes_create" :title="__('quotes.new_title')" :subtitle="__('app.common.required_hint')" />

    @if ($errorCount > 0)
        <div class="alert alert-err" role="alert">
            <div>
                <p class="font-semibold">{{ __('quotes.sections.errors_title') }}</p>
                <p>{{ trans_choice('quotes.sections.errors_count', $errorCount, ['count' => $errorCount]) }}</p>
                @error('file')<p>{{ $message }}</p>@enderror
            </div>
        </div>
    @endif

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="section-title">{{ __('quotes.sections.what') }}</h2>
                <p class="text-sm text-ink-muted">{{ __('quotes.sections.what_hint') }}</p>
            </div>
        </div>
        <div class="filter-panel" x-data="filterBar" :data-collapsed="isCollapsed()">
        <x-filter-toggle class="filter-toggle-inset" />
        <form method="GET" action="{{ route('quotes.create') }}" class="card-body flex flex-wrap items-end gap-3" x-data="autoSubmit" x-on:change="submit">
            <x-form.select name="product" class="w-full sm:flex-1" :label="__('quotes.fields.product')" required :options="$products->mapWithKeys(fn ($p) => [$p->uuid => $p->name])->all()"
                :value="$product?->uuid" :placeholder="__('quotes.fields.product_placeholder')" :hint="__('quotes.fields.product_hint')" />
            @if ($showAll)
                <input type="hidden" name="all" value="1">
            @endif
            <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('quotes.load_suppliers') }}</button>
        </form>
        </div>
    </section>

    @if ($product === null)
        <section class="card">
            <x-empty-state :title="__('quotes.pick_product_title')" :text="__('quotes.pick_product_text')" icon="quotes" />
        </section>
    @else
        <form id="quote-form" method="POST" action="{{ route('quotes.store') }}" class="flex flex-col gap-5" novalidate data-draft="quote-create" data-draft-notice="{{ __('app.ux.draft_restored') }}"
            x-data="quoteSuppliers" x-on:change="count"
            data-label-none="{{ __('quotes.create_none') }}" data-label-one="{{ __('quotes.create_one') }}" data-label-count="{{ __('quotes.create_count', ['count' => ':count']) }}">
            @csrf
            <input type="hidden" name="product" value="{{ $product->uuid }}">

            <section class="card">
                <div class="card-body form-grid">
                    @if ($see->tenders && $itemOptions !== [])
                        <x-form.select name="tender_item" class="span-full" :label="__('quotes.fields.tender_item')" :options="$itemOptions" :value="$chosenItem" :placeholder="__('quotes.fields.no_tender')" :hint="__('quotes.fields.tender_item_hint')" />
                    @endif
                    <x-form.input name="requested_at" type="date" :label="__('quotes.fields.requested_at')" :value="old('requested_at', $today)" required min="2000-01-01" :max="$today" />
                    <x-form.input name="reference_quantity" :label="__('quotes.fields.reference_quantity')" :value="$quantityDefault" required inputmode="decimal" data-decimals="3" autocomplete="off" placeholder="400" />
                    <x-form.input name="unit" :label="__('quotes.fields.unit')" :value="$unitDefault" maxlength="30" :hint="$unitSource ? null : __('quotes.fields.unit_hint')" />
                    @if ($see->products && ($product->description || $product->specification))
                        <div class="span-full min-w-0 rounded-md border border-line-soft bg-surface-alt p-3 text-sm">
                            <p class="field-label">{{ __('quotes.fields.reference_term') }}</p>
                            @if ($product->description)<p class="mt-1 whitespace-pre-line [overflow-wrap:anywhere]">{{ $product->description }}</p>@endif
                            @if ($product->specification)<p class="mt-1 whitespace-pre-line text-ink-soft [overflow-wrap:anywhere]">{{ $product->specification }}</p>@endif
                        </div>
                    @endif
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <div>
                        <h2 class="section-title">{{ __('quotes.sections.suppliers') }}</h2>
                        <p class="text-sm text-ink-muted">{{ __('quotes.sections.suppliers_hint') }}</p>
                    </div>
                    @if (! $showAll)
                        <a href="{{ route('quotes.create', array_filter(['product' => $product->uuid, 'tender_item' => $item?->uuid, 'all' => 1])) }}" class="btn btn-secondary max-sm:w-full">{{ __('quotes.show_all_suppliers') }}</a>
                    @endif
                </div>
                <div class="card-body flex flex-col gap-3">
                    <x-input-error name="suppliers" />
                    @if ($showAll && $suppliers->count() >= 200)
                        <p class="alert alert-warn" role="status">{{ __('quotes.suppliers_limit') }}</p>
                    @endif
                    @forelse ($suppliers as $supplier)
                        @php
                            $hasContacts = $supplier->contacts->isNotEmpty();
                            $primary = $supplier->contacts->firstWhere('is_primary', true) ?? $supplier->contacts->first();
                            $chosenContact = old('contacts.'.$supplier->uuid, $primary?->uuid);
                            $since = $waiting->get($supplier->id);
                        @endphp
                        <div data-option class="grid min-w-0 grid-cols-1 gap-3 rounded-md border border-line p-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] sm:items-center">
                            <label class="flex min-h-touch min-w-0 items-center gap-3 lg:min-h-[2.5rem] @if (! $hasContacts) opacity-70 @endif">
                                <input type="checkbox" class="checkbox" name="suppliers[]" value="{{ $supplier->uuid }}" data-supplier @checked(in_array($supplier->uuid, $selected, true)) @disabled(! $hasContacts)>
                                <span class="flex min-w-0 flex-col">
                                    <span class="font-medium [overflow-wrap:anywhere]">{{ $supplier->name }}</span>
                                    @if ($since)
                                        <span class="text-xs text-warning-fg">{{ __('quotes.awaiting_since', ['date' => \Carbon\CarbonImmutable::parse($since)->format('d/m')]) }}</span>
                                    @endif
                                </span>
                            </label>
                            @if ($hasContacts)
                                <div class="min-w-0">
                                    <label for="contact-{{ $supplier->uuid }}" class="sr-only">{{ __('quotes.fields.contact_for', ['name' => $supplier->name]) }}</label>
                                    <select x-picker id="contact-{{ $supplier->uuid }}" name="contacts[{{ $supplier->uuid }}]" class="input" @error('contacts.'.$supplier->uuid) aria-invalid="true" @enderror>
                                        @foreach ($supplier->contacts as $contact)
                                            <option value="{{ $contact->uuid }}" @selected($chosenContact === $contact->uuid)>{{ collect([$contact->name, $contact->displayPhone(), $contact->email])->filter()->implode(' · ') }}</option>
                                        @endforeach
                                    </select>
                                    @error('contacts.'.$supplier->uuid)<p class="field-error">{{ $message }}</p>@enderror
                                </div>
                            @else
                                <p class="text-sm text-ink-muted">
                                    {{ __('quotes.no_contact') }}
                                    @can('update', $supplier)
                                        <a href="{{ route('suppliers.show', $supplier) }}" class="link link-touch">{{ __('quotes.add_contact') }}</a>
                                    @endcan
                                </p>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-ink-muted">{{ $showAll ? __('quotes.no_suppliers_all') : __('quotes.no_suppliers') }}</p>
                    @endforelse
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <div>
                        <h2 class="section-title">{{ __('quotes.sections.conditions') }}</h2>
                        <p class="text-sm text-ink-muted">{{ __('quotes.sections.conditions_hint') }}</p>
                    </div>
                </div>
                <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-3 sm:gap-5">
                    <x-form.input name="target_price" :label="__('quotes.fields.target_price')" :value="old('target_price')" inputmode="decimal" autocomplete="off" placeholder="11,50" />
                    <x-form.input name="target_lead_time_days" type="number" :label="__('quotes.fields.target_lead_time')" :value="old('target_lead_time_days')" min="0" max="3650" inputmode="numeric" />
                    <x-form.input name="target_freight" :label="__('quotes.fields.target_freight')" :value="old('target_freight')" inputmode="decimal" autocomplete="off" placeholder="0,00" />
                </div>
            </section>

            <x-form-actions>
                <a href="{{ route('quotes.index') }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
                <button type="submit" class="btn btn-primary" x-text="submitLabel">{{ __('quotes.create_count', ['count' => max(1, count($selected))]) }}</button>
            </x-form-actions>
        </form>
    @endif
</x-layouts.app>

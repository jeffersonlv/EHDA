@php
    use App\Support\Money;
    use App\Support\OldInput;
    $editing = $purchase->exists;
    $item = $line->tenderItem;
    $title = __($editing ? 'post_sale.purchase.edit_title' : 'post_sale.purchase.new_title', ['number' => $item->number]);
    $action = $editing ? route('tenders.purchases.update', [$tender, $line]) : route('tenders.purchases.store', [$tender, $line]);
    $selectUrl = $editing ? route('tenders.purchases.edit', [$tender, $line]) : route('tenders.purchases.create', [$tender, $line]);
    $field = fn (string $name) => OldInput::string(old($name), $values[$name] ?? '');
    $supplierValue = OldInput::string(old('supplier'), (string) $selectedSupplier);
    $quoteValue = OldInput::string(old('quote'), (string) ($quote?->uuid ?? ''));
@endphp
<x-layouts.app :title="$title">
    <nav aria-label="{{ __('tenders.title') }}" class="-mb-3 text-sm text-ink-muted">
        <a href="{{ route('tenders.index') }}" class="link link-touch">{{ __('tenders.title') }}</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('tenders.post-sale.show', $tender) }}" class="link link-touch">{{ $tender->number }} · {{ __('tenders.nav.post_sale') }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $title }}</span>
    </nav>

    <x-page-header help="post_sale_purchase" :title="$title" :subtitle="__('post_sale.purchase.subtitle', ['note' => $line->note->number, 'quantity' => \App\Models\TenderItem::formatQuantity((string) $line->quantity), 'unit' => $item->unit, 'price' => Money::format(Money::toCents((string) $line->unit_price))])">
        <x-slot:actions>
            <a href="{{ route('tenders.post-sale.show', $tender) }}" class="btn btn-secondary max-lg:hidden">{{ __('app.actions.cancel') }}</a>
            <button type="submit" form="purchase-form" class="btn btn-primary max-lg:hidden">{{ __('post_sale.purchase.save') }}</button>
        </x-slot:actions>
    </x-page-header>

    @foreach ($notices as $notice)
        <div class="alert alert-warn" role="status"><p>{{ $notice }}</p></div>
    @endforeach

    @if ($errors->any())
        <div class="alert alert-err" role="alert">
            <div>
                <p class="font-semibold">{{ __('tenders.sections.errors_title') }}</p>
                <p>{{ trans_choice('tenders.sections.errors_count', $errors->count(), ['count' => $errors->count()]) }}</p>
            </div>
        </div>
    @endif

    @if ($see->quotes)
        {{-- Escolher o orçamento recarrega a tela com os valores sugeridos (GET, sem JS); nada é gravado aqui. --}}
        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="section-title">{{ __('post_sale.purchase.section_quote') }}</h2>
                    <p class="text-sm text-ink-muted">{{ __('post_sale.purchase.section_quote_hint') }}</p>
                </div>
            </div>
            <div class="card-body">
                @if ($quotes->isEmpty())
                    <p class="text-sm text-ink-muted">{{ __('post_sale.purchase.quote_none_available') }}</p>
                @else
                    <form method="GET" action="{{ $selectUrl }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div class="min-w-0 flex-1">
                            <label for="quote-pick" class="field-label">{{ __('post_sale.purchase.section_quote') }}</label>
                            <select x-picker id="quote-pick" name="quote" class="input">
                                <option value="">{{ __('post_sale.purchase.quote_none') }}</option>
                                @foreach ($quotes as $option)
                                    <option value="{{ $option->uuid }}" @selected($quote?->uuid === $option->uuid)>{{ $option->code() }}@if ($see->suppliers) · {{ $option->supplier?->name }}@endif · {{ Money::format(Money::toCents((string) $option->price)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn btn-secondary max-sm:w-full">{{ __('post_sale.purchase.quote_use') }}</button>
                    </form>
                @endif
                @if ($quote)
                    <p class="mt-3 text-sm text-ink-muted">{{ __('post_sale.purchase.quote_selected', ['code' => $quote->code(), 'supplier' => $see->suppliers ? $quote->supplier?->name : __('post_sale.purchase.supplier_hidden')]) }}</p>
                @endif
            </div>
        </section>
    @endif

    <form id="purchase-form" method="POST" action="{{ $action }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif
        @if ($see->quotes)
            <input type="hidden" name="quote" value="{{ $quoteValue }}">
        @endif

        <section class="card">
            <div class="card-header"><h2 class="section-title">{{ __('post_sale.purchase.section_data') }}</h2></div>
            <div class="card-body form-grid">
                @if ($see->suppliers)
                    <x-form.select name="supplier" :label="__('post_sale.purchase.supplier_label')" required :options="$suppliers" :value="$supplierValue" :placeholder="__('post_sale.purchase.supplier_placeholder')" />
                @endif
                <x-form.input name="purchased_at" type="date" :label="__('post_sale.purchase.purchased_at')" :value="OldInput::string(old('purchased_at'), $purchase->purchased_at?->format('Y-m-d') ?? $company->today()->toDateString())" required min="2000-01-01" max="2099-12-31" />
                <x-form.input name="unit_cost" :label="__('post_sale.purchase.unit_cost')" :value="$field('unit_cost')" required inputmode="decimal" autocomplete="off" maxlength="14" />
                <x-form.input name="freight" :label="__('post_sale.purchase.freight_label')" :value="$field('freight')" required inputmode="decimal" autocomplete="off" maxlength="14" :hint="__('post_sale.purchase.freight_hint')" />
                <x-form.input name="delivery_days" :label="__('post_sale.purchase.delivery_days')" :value="$field('delivery_days')" inputmode="numeric" autocomplete="off" maxlength="3" />
                <x-form.input name="estimated_tax_pct" :label="__('post_sale.purchase.tax')" :value="$field('estimated_tax_pct')" inputmode="decimal" autocomplete="off" maxlength="6" :hint="$see->calculator ? __('post_sale.purchase.tax_hint_sim') : __('post_sale.purchase.tax_hint')" />
            </div>
        </section>

        <x-form-actions>
            <a href="{{ route('tenders.post-sale.show', $tender) }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ __('post_sale.purchase.save') }}</button>
        </x-form-actions>
    </form>
</x-layouts.app>

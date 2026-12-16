@php
    use App\Support\Money;
    use App\Support\OldInput;
    $editing = $invoice->exists;
    $title = __($editing ? 'post_sale.invoice.edit_title' : 'post_sale.invoice.new_title', ['note' => $note->number]);
    $action = $editing ? route('tenders.invoices.update', [$tender, $note]) : route('tenders.invoices.store', [$tender, $note]);
    $noteAmount = Money::toCents((string) $note->amount);
    $name = fn ($item) => $canSeeProducts ? $item->product->name : __('tenders.hidden.product');
@endphp
<x-layouts.app :title="$title">
    <nav aria-label="{{ __('tenders.title') }}" class="-mb-3 text-sm text-ink-muted">
        <a href="{{ route('tenders.index') }}" class="link link-touch">{{ __('tenders.title') }}</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('tenders.post-sale.show', $tender) }}" class="link link-touch">{{ $tender->number }} · {{ __('tenders.nav.post_sale') }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $title }}</span>
    </nav>

    <x-page-header help="post_sale_invoice" :title="$title" :subtitle="__('post_sale.invoice.subtitle', ['amount' => Money::format($noteAmount)])">
        <x-slot:actions>
            <a href="{{ route('tenders.post-sale.show', $tender) }}" class="btn btn-secondary max-lg:hidden">{{ __('app.actions.cancel') }}</a>
            <button type="submit" form="invoice-form" class="btn btn-primary max-lg:hidden">{{ __('post_sale.invoice.save') }}</button>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->any())
        <div class="alert alert-err" role="alert">
            <div>
                <p class="font-semibold">{{ __('tenders.sections.errors_title') }}</p>
                <p>{{ trans_choice('tenders.sections.errors_count', $errors->count(), ['count' => $errors->count()]) }}</p>
            </div>
        </div>
    @endif

    <form id="invoice-form" method="POST" action="{{ $action }}" class="flex flex-col gap-5" novalidate x-data="invoiceForm">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-header"><h2 class="section-title">{{ __('post_sale.invoice.section_data') }}</h2></div>
            <div class="card-body form-grid">
                <x-form.input name="number" :label="__('post_sale.invoice.number')" :value="OldInput::string(old('number'), (string) $invoice->number)" required maxlength="40" autocomplete="off" />
                <x-form.input name="issued_at" type="date" :label="__('post_sale.invoice.issued_at')" :value="OldInput::string(old('issued_at'), $invoice->issued_at?->format('Y-m-d') ?? $company->today()->toDateString())" required min="2000-01-01" max="2099-12-31" />
                <x-form.input name="amount" :label="__('post_sale.invoice.amount')" :value="OldInput::string(old('amount'), Money::input((string) ($invoice->exists ? $invoice->amount : $note->amount)))" required inputmode="decimal" autocomplete="off" maxlength="17" :hint="__('post_sale.invoice.amount_hint', ['note' => Money::format($noteAmount)])" />
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="section-title">{{ __('post_sale.invoice.section_items') }}</h2>
                    <p class="text-sm text-ink-muted">{{ $see->financials ? __('post_sale.invoice.section_items_hint') : __('post_sale.invoice.section_items_hint_plain') }}</p>
                </div>
                @if ($see->financials && $lines->count() > 1)
                    <button type="button" class="btn btn-secondary hidden max-sm:w-full" x-ref="apply" x-on:click="applyAll">{{ __('post_sale.invoice.apply_all') }}</button>
                @endif
            </div>
            @error('items')
                <p class="field-error px-4 pt-3 sm:px-6">{{ $message }}</p>
            @enderror
            <ul class="divide-y divide-line-soft">
                @foreach ($lines as $i => $line)
                    @php $item = $line->tenderItem; @endphp
                    <li class="grid gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_12rem_12rem] sm:items-start sm:px-6">
                        <div class="min-w-0">
                            <p class="font-medium">{{ $item->number }}. {{ $name($item) }}</p>
                            <p class="text-sm text-ink-muted">{{ \App\Models\TenderItem::formatQuantity((string) $line->quantity) }} {{ $item->unit }} × {{ Money::format(Money::toCents((string) $line->unit_price)) }}</p>
                        </div>
                        <p class="tabular-nums text-sm sm:pt-2"><span class="block text-xs text-ink-muted">{{ __('post_sale.invoice.item_amount') }}</span>{{ $line->formattedSale() }}</p>
                        @if ($see->financials)
                            <input type="hidden" name="items[{{ $i }}][commitment_note_item]" value="{{ $line->uuid }}">
                            <x-form.input :name="'items['.$i.'][tax_pct]'" :label="__('post_sale.invoice.tax_label', ['number' => $item->number])" :value="OldInput::string(old('items.'.$i.'.tax_pct'), Money::inputTrim($line->invoiceItem?->tax_pct === null ? null : (string) $line->invoiceItem->tax_pct))" inputmode="decimal" autocomplete="off" maxlength="6" data-tax />
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="card-body border-t border-line-soft text-sm text-ink-muted">{{ $see->financials ? __('post_sale.invoice.tax_hint') : __('post_sale.invoice.tax_hidden') }}</p>
        </section>

        <x-form-actions>
            <a href="{{ route('tenders.post-sale.show', $tender) }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ __('post_sale.invoice.save') }}</button>
        </x-form-actions>
    </form>
</x-layouts.app>

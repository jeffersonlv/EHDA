{{-- Passo 3: nota fiscal por empenho. Número, data, valor e itens são do pós-venda; o tributo real só com "Margens". --}}
@php
    use App\Support\Money;
    $itemOf = fn ($line) => $tender->items->firstWhere('id', $line->tender_item_id);
    $productName = fn ($item) => $canSeeProducts ? $item->product->name : __('tenders.hidden.product');
    $perm = app(\App\Services\Permissions\PermissionResolver::class);
    $canInv = fn (\App\Enums\PermissionAction $a) => $perm->allows(auth()->user(), \App\Enums\Module::PostSale, $a);
    $money = fn (string $decimal) => Money::format(Money::toCents($decimal));
@endphp
<section class="card" id="invoices" data-collapsible x-data="collapsible('invoices')" :data-collapsed="isCollapsed()" x-on:post-sale-reveal.window="reveal($event)">
    <div class="card-header">
        <div>
            <h2 class="section-title">{{ __('post_sale.invoice.step_title') }}</h2>
            <p class="text-sm text-ink-muted">{{ __('post_sale.invoice.step_hint') }}</p>
        </div>
        <x-collapse-toggle />
    </div>
    @foreach ($tender->commitmentNotes as $note)
        @php $invoice = $note->invoice; @endphp
        <div class="border-t border-line-soft first:border-t-0" id="invoice-{{ $note->uuid }}">
            <div class="card-header">
                <div>
                    <h3 class="text-sm font-semibold">{{ __('post_sale.invoice.note') }} {{ $note->number }}</h3>
                    <p class="text-sm text-ink-muted tabular-nums">{{ $money((string) $note->amount) }}</p>
                </div>
                <div class="flex flex-wrap gap-2 max-sm:w-full [&>*]:max-sm:flex-1">
                    @if ($invoice === null)
                        @if ($canInv(\App\Enums\PermissionAction::Create))
                            <a href="{{ route('tenders.invoices.create', [$tender, $note]) }}" class="btn btn-secondary">{{ __('post_sale.invoice.register') }}<span class="sr-only"> {{ $note->number }}</span></a>
                        @endif
                    @else
                        @if ($canInv(\App\Enums\PermissionAction::Update))
                            <a href="{{ route('tenders.invoices.edit', [$tender, $note]) }}" class="btn btn-secondary">{{ __('post_sale.invoice.edit') }}<span class="sr-only"> {{ $note->number }}</span></a>
                        @endif
                        @if ($canInv(\App\Enums\PermissionAction::Delete))
                            <x-confirm-form :action="route('tenders.invoices.destroy', [$tender, $note])" method="DELETE" :confirm="__('post_sale.invoice.confirm_delete', ['number' => $invoice->number])">
                                <button type="submit" class="btn btn-secondary w-full text-danger-fg">{{ __('post_sale.invoice.delete') }}<span class="sr-only"> {{ $note->number }}</span></button>
                            </x-confirm-form>
                        @endif
                    @endif
                </div>
            </div>
            @if ($invoice === null)
                <div class="card-body pt-0"><p class="text-sm text-ink-muted">{{ __('post_sale.invoice.none') }}</p></div>
            @else
                <dl class="card-body data-list pt-0">
                    <div><dt>{{ __('post_sale.invoice.number') }}</dt><dd>{{ $invoice->number }}</dd></div>
                    <div><dt>{{ __('post_sale.invoice.issued_at') }}</dt><dd class="tabular-nums">{{ $invoice->issued_at->format(__('app.formats.date')) }}</dd></div>
                    <div><dt>{{ __('post_sale.invoice.amount') }}</dt><dd class="tabular-nums font-semibold">{{ $money((string) $invoice->amount) }}</dd></div>
                </dl>
                <x-post-sale.attachment :tender="$tender" :note="$note" kind="invoice" />
                @if (Money::toCents((string) $invoice->amount) !== Money::toCents((string) $note->amount))
                    <div class="card-body pt-0"><div class="alert alert-warn" role="status"><p>{{ __('post_sale.invoice.differs_inline', ['invoice' => $money((string) $invoice->amount), 'note' => $money((string) $note->amount)]) }}</p></div></div>
                @endif
                @php
                    $rows = $note->items->filter(fn ($l) => $l->invoiceItem !== null);
                    $sumCents = $rows->sum(fn ($l) => Money::toCents((string) $l->invoiceItem->amount));
                    $taxed = $rows->filter(fn ($l) => $l->invoiceItem->tax_pct !== null);
                    $taxCents = $taxed->sum(fn ($l) => $l->invoiceItem->actualTaxCents());
                    $taxedBase = $taxed->sum(fn ($l) => Money::toCents((string) $l->invoiceItem->amount));
                @endphp
                <table class="rtable">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('post_sale.invoice.item') }}</th>
                            <th scope="col">{{ __('post_sale.invoice.item_amount') }}</th>
                            @if ($see->financials)
                                <th scope="col">{{ __('post_sale.invoice.tax') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $line)
                            @php $item = $itemOf($line); $row = $line->invoiceItem; @endphp
                            <tr>
                                <td data-label="{{ __('post_sale.invoice.item') }}" class="font-medium">{{ $item->number }}. {{ $productName($item) }}</td>
                                <td data-label="{{ __('post_sale.invoice.item_amount') }}" class="tabular-nums">{{ $money((string) $row->amount) }}</td>
                                @if ($see->financials)
                                    <td data-label="{{ __('post_sale.invoice.tax') }}" class="tabular-nums">{{ $row->tax_pct === null ? __('post_sale.invoice.pending_tax') : Money::formatPercent((int) Money::percentToBasisPoints((string) $row->tax_pct)).' · '.Money::format((int) $row->actualTaxCents()) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row" class="px-4 py-3 text-left text-sm font-semibold max-sm:hidden">{{ __('post_sale.invoice.total') }}</th>
                            <td data-label="{{ __('post_sale.invoice.total') }}" class="tabular-nums px-4 py-3 text-sm font-semibold">{{ Money::format($sumCents) }}</td>
                            @if ($see->financials)
                                <td data-label="{{ __('post_sale.invoice.tax') }}" class="tabular-nums px-4 py-3 text-sm font-semibold">{{ $taxed->isEmpty() ? '—' : Money::format($taxCents) }}@if ($taxed->isNotEmpty())<span class="block text-xs font-normal text-ink-muted">{{ __('post_sale.invoice.effective', ['value' => Money::formatPercent(Money::roundDiv($taxCents * 10_000, $taxedBase))]) }} · {{ __('post_sale.invoice.count', ['count' => $taxed->count(), 'total' => $rows->count()]) }}</span>@endif</td>
                            @endif
                        </tr>
                    </tfoot>
                </table>
            @endif
        </div>
    @endforeach
</section>

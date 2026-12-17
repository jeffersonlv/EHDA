{{-- Passo 2: compra por item de empenho. Sem "Margens" os valores de compra nem são lidos; no lugar da ação, um aviso. --}}
@php
    use App\Support\Money;
    $itemOf = fn ($line) => $tender->items->firstWhere('id', $line->tender_item_id);
    $productName = fn ($item) => $canSeeProducts ? $item->product->name : __('tenders.hidden.product');
    $perm = app(\App\Services\Permissions\PermissionResolver::class);
    $can = fn (\App\Enums\PermissionAction $a) => $see->financials && $perm->allows(auth()->user(), \App\Enums\Module::PostSale, $a);
    $canCreate = $can(\App\Enums\PermissionAction::Create);
    $canUpdate = $can(\App\Enums\PermissionAction::Update);
    $canDelete = $can(\App\Enums\PermissionAction::Delete);
    // M6a: recebimento não depende de "Margens" (não toca valor de compra).
    $canReceive = $perm->allows(auth()->user(), \App\Enums\Module::PostSale, \App\Enums\PermissionAction::Update);
@endphp
<section class="card" id="purchases" data-collapsible x-data="collapsible('purchases')" :data-collapsed="isCollapsed()" x-on:post-sale-reveal.window="reveal($event)">
    <div class="card-header">
        <div>
            <h2 class="section-title">{{ __('post_sale.purchase.step_title') }}</h2>
            <p class="text-sm text-ink-muted">{{ __('post_sale.purchase.step_hint') }}</p>
        </div>
        <x-collapse-toggle />
    </div>
    @if (! $see->financials)
        <div class="card-body">
            <div class="alert alert-warn flex-col gap-1" role="status">
                <p class="font-semibold">{{ __('post_sale.purchase.needs_financials_title') }}</p>
                <p>{{ __('post_sale.purchase.needs_financials') }}</p>
            </div>
        </div>
    @elseif (! $see->suppliers)
        <div class="card-body">
            <div class="alert alert-warn" role="status"><p>{{ __('post_sale.purchase.needs_suppliers') }}</p></div>
        </div>
    @endif
    <table class="rtable">
        <thead>
            <tr>
                <th scope="col">{{ __('post_sale.purchase.item') }}</th>
                <th scope="col">{{ __('post_sale.purchase.supplier') }}</th>
                <th scope="col">{{ __('post_sale.purchase.date') }}</th>
                @if ($see->financials)
                    <th scope="col">{{ __('post_sale.purchase.cost') }}</th>
                    <th scope="col">{{ __('post_sale.purchase.product_value') }}</th>
                    <th scope="col">{{ __('post_sale.purchase.freight') }}</th>
                @endif
                <th scope="col">{{ __('post_sale.purchase.delivery') }}</th>
                @if ($see->financials)
                    <th scope="col">{{ __('post_sale.purchase.gross_margin') }}</th>
                @endif
                <th scope="col"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as [$note, $line])
                @php $item = $itemOf($line); $purchase = $line->purchase; $margin = $margins[$line->getKey()] ?? null; @endphp
                <tr>
                    <td data-label="{{ __('post_sale.purchase.item') }}" class="font-medium">{{ $item->number }}. {{ $productName($item) }}<span class="block text-xs font-normal text-ink-muted">{{ $note->number }}</span></td>
                    <td data-label="{{ __('post_sale.purchase.supplier') }}">{{ $purchase === null ? __('post_sale.purchase.none') : ($see->suppliers ? $purchase->supplier?->name : __('post_sale.purchase.supplier_hidden')) }}</td>
                    <td data-label="{{ __('post_sale.purchase.date') }}" class="tabular-nums whitespace-nowrap">{{ $purchase?->purchased_at->format(__('app.formats.date')) ?? '—' }}</td>
                    @if ($see->financials)
                        <td data-label="{{ __('post_sale.purchase.cost') }}" class="tabular-nums">{{ $purchase === null ? '—' : \App\Models\TenderItem::formatQuantity((string) $line->quantity).' × '.Money::format(Money::toCents((string) $purchase->unit_cost)) }}</td>
                        <td data-label="{{ __('post_sale.purchase.product_value') }}" class="tabular-nums">{{ $margin === null ? '—' : Money::format($margin->productCents) }}</td>
                        <td data-label="{{ __('post_sale.purchase.freight') }}" class="tabular-nums">{{ $purchase === null ? '—' : Money::format(Money::toCents((string) $purchase->freight)) }}</td>
                    @endif
                    <td data-label="{{ __('post_sale.purchase.delivery') }}" class="tabular-nums">{{ $purchase?->delivery_days === null ? '—' : __('post_sale.purchase.delivery_value', ['days' => $purchase->delivery_days, 'date' => $purchase->delivery_due_at->format('d/m')]) }}@if ($purchase?->received_at !== null)<span class="block text-xs text-success-fg">{{ __('post_sale.purchase.received_on', ['date' => $purchase->received_at->format('d/m')]) }}</span>@endif</td>
                    @if ($see->financials)
                        <td data-label="{{ __('post_sale.purchase.gross_margin') }}" class="tabular-nums">{{ $margin === null ? '—' : Money::format($margin->grossMarginCents).' · '.Money::formatPercent($margin->grossMarginBp) }}</td>
                    @endif
                    <td @if ($canCreate || $canUpdate || $canDelete || ($canReceive && $purchase !== null)) data-label="{{ __('app.actions.row_actions') }}" @else class="max-sm:hidden" @endif>
                        <div class="flex flex-wrap gap-2">
                            @if ($purchase === null)
                                @if ($canCreate && ! $see->suppliers)
                                    <span class="text-sm text-ink-muted">{{ __('post_sale.purchase.needs_suppliers_short') }}</span>
                                @elseif ($canCreate)
                                    <a href="{{ route('tenders.purchases.create', [$tender, $line]) }}" class="btn btn-secondary">{{ __('post_sale.purchase.register') }}<span class="sr-only"> {{ $item->number }}</span></a>
                                @endif
                            @else
                                @if ($canReceive)
                                    @if ($purchase->received_at === null)
                                        <form method="POST" action="{{ route('tenders.purchases.received', [$tender, $line]) }}">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="btn btn-secondary">{{ __('post_sale.purchase.mark_received') }}<span class="sr-only"> {{ $item->number }}</span></button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('tenders.purchases.unreceived', [$tender, $line]) }}">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-secondary">{{ __('post_sale.purchase.undo_received') }}<span class="sr-only"> {{ $item->number }}</span></button>
                                        </form>
                                    @endif
                                @endif
                                @if ($canUpdate)
                                    <a href="{{ route('tenders.purchases.edit', [$tender, $line]) }}" class="btn btn-secondary">{{ __('post_sale.purchase.edit') }}<span class="sr-only"> {{ $item->number }}</span></a>
                                @endif
                                @if ($canDelete)
                                    <x-confirm-form :action="route('tenders.purchases.destroy', [$tender, $line])" method="DELETE" :confirm="__('post_sale.purchase.confirm_delete', ['number' => $item->number])">
                                        <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('post_sale.purchase.delete') }}<span class="sr-only"> {{ $item->number }}</span></button>
                                    </x-confirm-form>
                                @endif
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>

@php
    use App\Support\Money;
    use App\Support\Pricing\PriceCalculator;
@endphp
{{-- Tabela/cards das simulações salvas (bloco da calculadora e lista completa). Margem líquida só com "Ver Margens". --}}
<table class="rtable rtable-wide rtable-tight">
    <thead>
        <tr>
            <th scope="col">{{ __('price_simulations.col_simulation') }}</th>
            <th scope="col">{{ __('price_simulations.col_origin') }}</th>
            <th scope="col">{{ __('price_simulations.col_final_price') }}</th>
            <th scope="col">{{ __('price_simulations.col_reference') }}</th>
            @if ($see->margins)
                <th scope="col">{{ __('price_simulations.col_net_margin') }}</th>
            @endif
            <th scope="col">{{ __('price_simulations.verdict') }}</th>
            <th scope="col">{{ __('price_simulations.col_saved_at') }}</th>
            <th scope="col"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
        </tr>
    </thead>
    <tbody>
        @foreach ($simulations as $s)
            @php
                $r = $s->tryResult(); // REV10-02: fora da faixa, usa o valor gravado e deixa a margem vazia
                $origin = $s->origin();
                $item = $see->tenders && $s->relationLoaded('tenderItem') ? $s->tenderItem : null;
                $quote = $see->quotes && $s->relationLoaded('quote') ? $s->quote : null;
                $label = $s->label($see);
            @endphp
            <tr>
                <td data-label="{{ __('price_simulations.col_simulation') }}" class="cell-main">
                    <span class="flex min-w-0 flex-col">
                        <a href="{{ route('price-simulations.show', $s) }}" class="link link-touch font-medium">{{ $label }}</a>
                        @if ($s->relationLoaded('product') && $s->product && $label !== $s->product->name && ! str_contains($label, $s->product->name))
                            <span class="text-xs text-ink-muted">{{ $s->product->name }}</span>
                        @endif
                    </span>
                </td>
                <td data-label="{{ __('price_simulations.col_origin') }}">
                    @if ($origin === 'quote')
                        <span class="flex min-w-0 flex-col"><span>{{ __('price_simulations.origin_quote') }}</span>@if ($quote)<span class="text-xs text-ink-muted">{{ $quote->code() }} · {{ $quote->supplier->name }}</span>@endif</span>
                    @elseif ($origin === 'tender_item')
                        <span class="flex min-w-0 flex-col"><span>{{ __('price_simulations.origin_tender_item') }}</span>@if ($item)<span class="text-xs text-ink-muted">{{ $item->tender->number }} · {{ __('price_simulations.item_n', ['number' => $item->number]) }}</span>@endif</span>
                    @else
                        {{ __('price_simulations.standalone') }}
                    @endif
                </td>
                <td data-label="{{ __('price_simulations.col_final_price') }}" class="whitespace-nowrap font-semibold tabular-nums">{{ Money::format($r?->finalCents ?? Money::toCents((string) $s->final_price)) }}</td>
                <td data-label="{{ __('price_simulations.col_reference') }}" class="whitespace-nowrap tabular-nums">{{ $s->reference_price === null ? __('app.common.none') : Money::format(Money::toCents((string) $s->reference_price)) }}</td>
                @if ($see->margins)
                    <td data-label="{{ __('price_simulations.col_net_margin') }}" class="whitespace-nowrap tabular-nums">{{ $r?->netMarginCents === null ? __('app.common.none') : Money::format($r->netMarginCents).' · '.Money::formatPercent((int) $r->netMarginBp) }}</td>
                @endif
                <td data-label="{{ __('price_simulations.verdict') }}"><x-pricing.verdict-badge :verdict="$s->verdict()" /></td>
                <td data-label="{{ __('price_simulations.col_saved_at') }}">
                    <span class="flex min-w-0 flex-col">
                        <span class="whitespace-nowrap tabular-nums">{{ $s->created_at->setTimezone($company->timezone())->format(__('app.formats.date')) }}</span>
                        @if ($s->relationLoaded('creator') && $s->creator)<span class="text-xs text-ink-muted">{{ $s->creator->name }}</span>@endif
                    </span>
                </td>
                <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                    <x-row-actions :delete-url="auth()->user()->can('delete', $s) ? route('price-simulations.destroy', $s) : null" :confirm="__('price_simulations.confirm_delete', ['title' => $label])" :name="$label">
                        <a href="{{ route('price-simulations.show', $s) }}" class="btn btn-secondary">{{ __('price_simulations.open') }}<span class="sr-only"> {{ $label }}</span></a>
                    </x-row-actions>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

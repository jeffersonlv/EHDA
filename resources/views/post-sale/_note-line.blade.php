{{-- Uma linha da nota de empenho. $index pode ser "__INDEX__" (template do Alpine). --}}
@php
    use App\Support\Money;
    $prefix = "items.{$index}.";
    $err = fn (string $field) => $errors->first($prefix.$field);
    $selected = $row['tender_item'] ?? null;
    $total = '—';
    try {
        $total = Money::format(\App\Support\PostSale\AwardedTotal::cents(\App\Support\BrazilianNumber::parseMoney((string) ($row['unit_price'] ?? '')), \App\Support\BrazilianNumber::parse((string) ($row['quantity'] ?? ''))));
    } catch (\App\Support\PostSale\PostSaleException) {
    }
    $hint = $selected ? ($itemOptions->firstWhere('uuid', $selected)['hint'] ?? '') : '';
@endphp
<li data-line class="rounded-lg border border-line p-4 sm:grid sm:grid-cols-[minmax(0,1fr)_9rem_9rem_9rem_auto] sm:items-start sm:gap-3 sm:rounded-none sm:border-0 sm:border-b sm:border-line-soft sm:px-0 sm:py-3">
    @php $id = "item-{$index}-tender_item"; $message = $err('tender_item'); @endphp
    <div class="min-w-0">
        <label for="{{ $id }}" class="field-label sm:sr-only">{{ __('post_sale.note.item') }} <span class="field-required" aria-hidden="true">*</span></label>
        <select x-picker id="{{ $id }}" name="items[{{ $index }}][tender_item]" class="input" required x-on:change="pick"
                @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            <option value="">{{ __('post_sale.note.item_placeholder') }}</option>
            @foreach ($itemOptions as $option)
                <option value="{{ $option['uuid'] }}" data-price="{{ $option['price'] }}" data-hint="{{ $option['hint'] }}" @selected($selected === $option['uuid'])>{{ $option['label'] }}</option>
            @endforeach
        </select>
        <p class="field-hint" data-hint>{{ $hint }}</p>
        @if ($message)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@endif
    </div>

    <div class="mt-3 grid grid-cols-2 gap-3 sm:contents">
        @php $id = "item-{$index}-quantity"; $message = $err('quantity'); @endphp
        <div class="min-w-0">
            <label for="{{ $id }}" class="field-label sm:sr-only">{{ __('post_sale.note.quantity') }} <span class="field-required" aria-hidden="true">*</span></label>
            <input id="{{ $id }}" name="items[{{ $index }}][quantity]" type="text" inputmode="decimal" data-decimals="3" maxlength="20" autocomplete="off" value="{{ $row['quantity'] ?? '' }}" class="input tabular-nums" required data-quantity
                   @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            @if ($message)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@endif
        </div>

        @php $id = "item-{$index}-unit_price"; $message = $err('unit_price'); @endphp
        <div class="min-w-0">
            <label for="{{ $id }}" class="field-label sm:sr-only">{{ __('post_sale.note.unit_price') }} <span class="field-required" aria-hidden="true">*</span></label>
            <input id="{{ $id }}" name="items[{{ $index }}][unit_price]" type="text" inputmode="decimal" maxlength="20" autocomplete="off" value="{{ $row['unit_price'] ?? '' }}" class="input tabular-nums" required data-price
                   @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            @if ($message)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@endif
        </div>
    </div>

    <div class="mt-3 flex items-center justify-between gap-3 sm:mt-0 sm:block sm:pt-2.5">
        <span class="text-xs font-semibold text-ink-muted sm:sr-only">{{ __('post_sale.note.total') }}</span>
        <span class="text-sm font-semibold tabular-nums" data-total>{{ $total }}</span>
    </div>

    <div class="mt-3 sm:mt-0">
        <button type="button" x-on:click="remove" class="btn btn-secondary w-full text-danger-fg">{{ __('post_sale.note.remove_item') }}</button>
    </div>
</li>

{{-- Uma linha de item do edital. $index pode ser "__INDEX__" (template do Alpine). --}}
@php
    $prefix = "items.{$index}.";
    $err = fn (string $field) => $errors->first($prefix.$field);
    $locked = (bool) ($item['locked'] ?? false);
    $rowError = $err('uuid');
@endphp
<li data-item @if ($locked) data-locked="1" @endif class="rounded-lg border border-line p-4 sm:grid sm:grid-cols-[5.5rem_minmax(0,1fr)_8rem_8rem_9rem_auto] sm:items-start sm:gap-3 sm:rounded-none sm:border-0 sm:border-b sm:border-line-soft sm:px-0 sm:py-3">
    @if (! empty($item['uuid']))
        <input type="hidden" name="items[{{ $index }}][uuid]" value="{{ $item['uuid'] }}">
    @endif
    <div class="grid grid-cols-2 gap-3 sm:contents">
        @php $id = "item-{$index}-number"; $message = $err('number'); @endphp
        <div class="min-w-0">
            <label for="{{ $id }}" class="field-label sm:sr-only">{{ __('tenders.items.number_label') }} <span class="field-required" aria-hidden="true">*</span></label>
            <input id="{{ $id }}" name="items[{{ $index }}][number]" type="number" min="1" max="9999" step="1" inputmode="numeric" value="{{ $item['number'] ?? '' }}" class="input sm:mt-0" required data-number
                   @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            @if ($message)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@endif
        </div>

        @php $id = "item-{$index}-product"; $message = $err('product'); @endphp
        <div class="col-span-2 min-w-0 sm:col-span-1" @if ($canSeeProducts) x-data="productPicker" data-empty-label="{{ __('tenders.items.product_search_empty') }}" data-more-label="{{ __('tenders.items.product_search_more') }}" @endif>
            <label for="{{ $id }}" class="field-label sm:sr-only">{{ __('tenders.items.product') }} <span class="field-required" aria-hidden="true">*</span></label>
            @if (! $canSeeProducts)
                {{-- Regra do M1 (SEC1-01): sem "Ver" em Produtos o item mantém o produto salvo (o servidor descarta o campo). --}}
                <input id="{{ $id }}" type="text" value="{{ __('tenders.hidden.product_short') }}" class="input text-ink-muted sm:mt-0" readonly
                       @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            @else
                @if ($locked)
                    <input type="hidden" name="items[{{ $index }}][product]" value="{{ $item['product'] ?? '' }}">
                @endif
                {{-- Busca de produto (A01): com JS o campo abaixo substitui o <select>; sem JS o <select> segue funcionando. --}}
                <div x-ref="pickSearch" class="relative hidden">
                    <input type="text" x-ref="pickInput" data-product-input role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" spellcheck="false"
                           placeholder="{{ __('tenders.items.product_search_placeholder') }}" class="input sm:mt-0"
                           x-on:input="typed" x-on:focus="show" x-on:blur="leave" x-on:keydown="keydown" x-bind:aria-expanded="expanded" x-bind:aria-activedescendant="activeId">
                    <ul x-ref="pickList" role="listbox" hidden x-bind:hidden="closed"
                        class="absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-md border border-line bg-surface py-1 shadow-lg"></ul>
                </div>
                <select id="{{ $id }}" x-ref="pickSelect" data-product-select @unless ($locked) name="items[{{ $index }}][product]" @endunless class="input sm:mt-0" required x-on:change="fillUnit" @disabled($locked)
                        @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
                    <option value="">{{ __('tenders.items.product_placeholder') }}</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->uuid }}" data-unit="{{ $product->unit }}" data-name="{{ $product->name }}" data-type="{{ $product->type->label() }}" data-segment="{{ $product->segment?->name }}" @selected(($item['product'] ?? null) === $product->uuid)>{{ $product->name }} · {{ $product->type->label() }}</option>
                    @endforeach
                </select>
                @if ($canCreateProduct && ! $locked)
                    <p class="mt-1 text-sm"><a href="{{ route('products.create') }}" class="link link-touch" x-on:click="openProduct">+ {{ __('tenders.quick.new') }}<span class="sr-only"> {{ __('tenders.quick.product_title') }}</span></a></p>
                @endif
            @endif
            @if ($message)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@endif
        </div>

        @php $id = "item-{$index}-quantity"; $message = $err('quantity'); @endphp
        <div class="min-w-0">
            <label for="{{ $id }}" class="field-label sm:sr-only">{{ __('tenders.items.quantity') }} <span class="field-required" aria-hidden="true">*</span></label>
            <input id="{{ $id }}" name="items[{{ $index }}][quantity]" type="text" inputmode="decimal" maxlength="20" value="{{ $item['quantity'] ?? '' }}" class="input tabular-nums sm:mt-0" required autocomplete="off" @readonly($locked)
                   @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            @if ($message)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@endif
        </div>

        @php $id = "item-{$index}-unit"; $message = $err('unit'); @endphp
        <div class="min-w-0">
            <label for="{{ $id }}" class="field-label sm:sr-only">{{ __('tenders.items.unit') }}</label>
            <input id="{{ $id }}" name="items[{{ $index }}][unit]" type="text" maxlength="30" value="{{ $item['unit'] ?? '' }}" class="input sm:mt-0" autocomplete="off" data-unit-input data-auto="{{ $item['unit'] ?? '' }}" @readonly($locked)
                   @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            @if ($message)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@endif
        </div>
        @php $id = "item-{$index}-reference-price"; $message = $err('reference_price'); @endphp
        <div class="col-span-2 min-w-0 sm:col-span-1">
            <label for="{{ $id }}" class="field-label sm:sr-only">{{ __('tenders.items.reference_price') }}</label>
            {{-- M4 (P5): valor de referência unitário (opcional); não é travado pelo resultado do item. --}}
            <input id="{{ $id }}" name="items[{{ $index }}][reference_price]" type="text" inputmode="decimal" maxlength="14" value="{{ $item['reference_price'] ?? '' }}" class="input tabular-nums sm:mt-0" autocomplete="off" placeholder="{{ __('tenders.items.reference_price_placeholder') }}"
                   @if ($message) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
            @if ($message)<p id="{{ $id }}-error" class="field-error">{{ $message }}</p>@endif
        </div>
    </div>
    <div class="mt-3 flex items-start justify-end sm:mt-0">
        @if ($locked)
            <span class="badge badge-neutral">{{ __('tenders.items.locked_short') }}<span class="sr-only">: {{ __('tenders.items.locked') }}</span></span>
        @else
            <button type="button" x-on:click="remove" class="btn btn-secondary text-danger-fg max-sm:w-full">{{ __('app.actions.remove') }}<span class="sr-only"> {{ __('tenders.items.remove') }}</span></button>
        @endif
    </div>
    @if ($rowError)
        <p class="field-error sm:col-span-6">{{ $rowError }}</p>
    @endif
</li>

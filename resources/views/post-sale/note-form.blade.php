@php
    use App\Support\Money;
    $editing = $note->exists;
    $title = $editing ? __('post_sale.note.edit_title', ['number' => $note->number]) : __('post_sale.note.new_title');
    $name = fn ($item) => $canSeeProducts ? $item->product->name : __('post_sale.note.hidden_product');

    // Linhas: do old() (volta de erro), do banco (edição) ou uma por item vencido com saldo (criação).
    $oldLines = old('items');
    if (is_array($oldLines)) {
        $rows = array_values(array_map(fn ($r) => \App\Support\OldInput::scalars($r, ['tender_item', 'quantity', 'unit_price']), array_filter($oldLines, 'is_array')));
    } elseif ($editing) {
        $rows = $lines;
    } else {
        $rows = $won->filter(fn ($i) => $i->wonQuantityMilli() > ($others[$i->uuid] ?? 0))->map(fn ($i) => [
            'tender_item' => $i->uuid,
            'quantity' => Money::inputTrim(Money::fromMilli($i->wonQuantityMilli() - ($others[$i->uuid] ?? 0))),
            'unit_price' => $i->awarded_unit_price === null ? '' : Money::input((string) $i->awarded_unit_price),
        ])->values()->all();
    }
    $hasRoom = $won->contains(fn ($i) => $i->wonQuantityMilli() > ($others[$i->uuid] ?? 0)) || $editing;
    $itemOptions = $won->map(fn ($i) => [
        'uuid' => $i->uuid,
        'label' => $i->number.'. '.$name($i).' — '.$i->formattedQuantity().' '.$i->unit,
        'price' => $i->awarded_unit_price === null ? '' : Money::input((string) $i->awarded_unit_price),
        'hint' => __('post_sale.note.available', ['value' => Money::formatMilli(max(0, $i->wonQuantityMilli() - ($others[$i->uuid] ?? 0))), 'unit' => $i->unit]),
    ]);
    $sumCents = 0;
    foreach ($rows as $row) {
        try {
            $sumCents += \App\Support\PostSale\AwardedTotal::cents(\App\Support\BrazilianNumber::parseMoney((string) ($row['unit_price'] ?? '')), \App\Support\BrazilianNumber::parse((string) ($row['quantity'] ?? '')));
        } catch (\App\Support\PostSale\PostSaleException) {
        }
    }
    $nextIndex = count($rows);
@endphp
<x-layouts.app :title="$title">
    <nav aria-label="{{ __('tenders.title') }}" class="-mb-3 text-sm text-ink-muted">
        <a href="{{ route('tenders.index') }}" class="link link-touch">{{ __('tenders.title') }}</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('tenders.post-sale.show', $tender) }}" class="link link-touch">{{ $tender->number }} · {{ __('tenders.nav.post_sale') }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $editing ? __('app.actions.edit') : __('post_sale.note.new_title') }}</span>
    </nav>

    <x-page-header help="post_sale_note" :title="$title" :subtitle="__('post_sale.note.subtitle', ['number' => $tender->number, 'count' => $won->count()])">
        <x-slot:actions>
            <a href="{{ route('tenders.post-sale.show', $tender) }}" class="btn btn-secondary max-lg:hidden">{{ __('app.actions.cancel') }}</a>
            <button type="submit" form="note-form" class="btn btn-primary max-lg:hidden">{{ __('post_sale.note.save') }}</button>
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

    @if (! $hasRoom)
        <div class="alert alert-warn" role="status"><p>{{ __('post_sale.note.no_items_left') }}</p></div>
    @endif

    <form id="note-form" method="POST" class="flex flex-col gap-5" novalidate
          action="{{ $editing ? route('tenders.commitment-notes.update', [$tender, $note]) : route('tenders.commitment-notes.store', $tender) }}">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-header"><h2 class="section-title">{{ __('post_sale.note.section_data') }}</h2></div>
            <div class="card-body form-grid">
                <x-form.input name="number" :label="__('post_sale.note.number')" :value="\App\Support\OldInput::string(old('number'), (string) $note->number)" required maxlength="40" autocomplete="off" :placeholder="__('post_sale.note.number_placeholder')" />
                <x-form.input name="issued_at" type="date" :label="__('post_sale.note.issued_at')" :value="\App\Support\OldInput::string(old('issued_at'), $note->issued_at?->format('Y-m-d') ?? $company->today()->toDateString())" required min="2000-01-01" max="2099-12-31" />
            </div>
        </section>

        <section class="card" id="items" x-data="commitmentItems" data-next="{{ $nextIndex }}" x-on:input="recalc">
            <div class="card-header">
                <div>
                    <h2 class="section-title">{{ __('post_sale.note.section_items') }}</h2>
                    <p class="text-sm text-ink-muted">{{ __('post_sale.note.section_items_hint') }}</p>
                </div>
            </div>
            <div class="card-body flex flex-col gap-3">
                <x-input-error name="items" />
                <div class="hidden grid-cols-[minmax(0,1fr)_9rem_9rem_9rem_auto] gap-3 border-b border-line pb-2 text-xs font-semibold uppercase tracking-wide text-ink-muted sm:grid" aria-hidden="true">
                    <span>{{ __('post_sale.note.item') }} *</span>
                    <span>{{ __('post_sale.note.quantity') }} *</span>
                    <span>{{ __('post_sale.note.unit_price') }} *</span>
                    <span>{{ __('post_sale.note.total') }}</span>
                    <span class="w-24"></span>
                </div>
                <ul x-ref="list" class="flex flex-col gap-3 sm:gap-4">
                    @foreach ($rows as $i => $row)
                        @include('post-sale._note-line', ['index' => $i, 'row' => $row, 'itemOptions' => $itemOptions])
                    @endforeach
                </ul>
                <template x-ref="template">
                    @include('post-sale._note-line', ['index' => '__INDEX__', 'row' => [], 'itemOptions' => $itemOptions])
                </template>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="button" x-on:click="add" class="btn btn-secondary border-dashed max-sm:w-full">+ {{ __('post_sale.note.add_item') }}</button>
                    <p class="text-sm font-semibold">{{ __('post_sale.note.total_label') }}: <span class="tabular-nums" x-ref="sum">{{ Money::format($sumCents) }}</span></p>
                </div>
                <p class="field-hint">{{ __('post_sale.note.unit_price_hint') }}</p>
            </div>
        </section>

        <x-form-actions>
            <a href="{{ route('tenders.post-sale.show', $tender) }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ __('post_sale.note.save') }}</button>
        </x-form-actions>
    </form>
</x-layouts.app>

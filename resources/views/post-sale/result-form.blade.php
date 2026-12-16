@php
    use App\Enums\TenderItemResult;
    use App\Support\Money;
    $local = $tender->localSessionAt($company);
    $items = $tender->items;
    $old = collect(is_array(old('items')) ? old('items') : [])->filter(fn ($row) => is_array($row))->map(fn ($row) => \App\Support\OldInput::scalars($row, ['uuid', 'result', 'position', 'awarded_unit_price']))->keyBy('uuid');
    $options = collect(TenderItemResult::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all();
    $applyOptions = collect(TenderItemResult::informed())->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all();

    // Linhas: do old() (volta de erro ou "Aplicar a todos" sem JS) ou do banco.
    $rows = $items->map(function ($item) use ($old, $lockedIds) {
        $row = $old->get($item->uuid);
        $locked = isset($lockedIds[$item->getKey()]);

        return [
            'item' => $item,
            'locked' => $locked,
            'result' => $row['result'] ?? $item->result->value,
            'position' => $row['position'] ?? ($item->position ?? ''),
            'price' => $row['awarded_unit_price'] ?? ($item->awarded_unit_price === null ? '' : Money::input((string) $item->awarded_unit_price)), // texto digitado ou pt-BR do banco (R1b)
        ];
    });

    // Resumo inicial (o JS recalcula ao vivo; o servidor decide ao salvar).
    $counts = $rows->countBy('result');
    $wonCount = $counts[TenderItemResult::Won->value] ?? 0;
    $totalCents = 0;
    foreach ($rows->where('result', TenderItemResult::Won->value) as $r) {
        try {
            $totalCents += \App\Support\PostSale\AwardedTotal::cents(\App\Support\BrazilianNumber::parseMoney((string) $r['price']), (string) $r['item']->quantity);
        } catch (\App\Support\PostSale\PostSaleException) {
        }
    }
    $parts = [];
    $texts = ['won_of' => __('tenders.summary.won_of'), 'total' => __('post_sale.result.summary_total'), 'na' => __('post_sale.result.not_applicable'), 'note' => []];
    foreach (TenderItemResult::informed() as $result) {
        if ($result === TenderItemResult::Won) {
            continue;
        }
        $texts['parts'][$result->value] = ['one' => trans_choice('tenders.result_summary.'.$result->value, 1, ['count' => 1]), 'many' => trans_choice('tenders.result_summary.'.$result->value, 2)];
        if (($counts[$result->value] ?? 0) > 0) {
            $parts[] = trans_choice('tenders.result_summary.'.$result->value, $counts[$result->value], ['count' => $counts[$result->value]]);
        }
    }
    $texts['note'] = ['zero' => trans_choice('post_sale.result.note_text', 0), 'one' => trans_choice('post_sale.result.note_text', 1), 'many' => trans_choice('post_sale.result.note_text', 2)];
    $errorCount = $errors->count();
@endphp
<x-layouts.app :title="__('post_sale.result.title', ['number' => $tender->number])">
    <nav aria-label="{{ __('tenders.title') }}" class="-mb-3 text-sm text-ink-muted">
        <a href="{{ route('tenders.index') }}" class="link link-touch">{{ __('tenders.title') }}</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('tenders.results.show', $tender) }}" class="link link-touch">{{ $tender->number }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ __('post_sale.result.inform') }}</span>
    </nav>

    <x-page-header help="post_sale_result" :title="__('post_sale.result.title', ['number' => $tender->number])" :subtitle="__('post_sale.result.subtitle', ['date' => $local->format(__('app.formats.date')), 'time' => $local->format('H:i'), 'count' => $items->count()])">
        @if ($sessionPassed && $items->isNotEmpty())
            <x-slot:actions>
                <a href="{{ route('tenders.results.show', $tender) }}" class="btn btn-secondary max-lg:hidden">{{ __('app.actions.cancel') }}</a>
                <button type="submit" form="result-form" class="btn btn-primary max-lg:hidden">{{ __('post_sale.result.save') }}</button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if (! $sessionPassed)
        <div class="alert alert-warn flex-col gap-1" role="status">
            <p class="font-semibold">{{ __('post_sale.result.session_not_yet_title') }}</p>
            <p>{{ __('post_sale.result.session_not_yet_text', ['date' => $local->format(__('app.formats.date')), 'time' => $local->format('H:i')]) }}</p>
            <p><a href="{{ route('tenders.results.show', $tender) }}" class="link link-touch">{{ __('tenders.nav.result') }}</a></p>
        </div>
    @else
        @if ($errorCount > 0)
            <div class="alert alert-err" role="alert">
                <div>
                    <p class="font-semibold">{{ __('post_sale.result.errors_title') }}</p>
                    <x-input-error name="items" />
                </div>
            </div>
        @endif

        <form id="result-form" method="POST" action="{{ route('tenders.results.update', $tender) }}" class="flex flex-col gap-5" novalidate
              x-data="resultForm" x-on:input="refresh" x-on:change="refresh" data-texts="{{ json_encode($texts, JSON_UNESCAPED_UNICODE) }}">
            @csrf
            @method('PUT')

            <section class="card">
                <div class="card-header"><h2 class="section-title">{{ __('post_sale.result.apply_title') }}</h2></div>
                <div class="card-body flex flex-col gap-3">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        <x-form.select name="apply_all" :label="__('post_sale.result.apply_label')" :options="$applyOptions" :value="\App\Support\OldInput::string(old('apply_all'))" :placeholder="__('post_sale.result.apply_placeholder')" class="sm:w-64" x-ref="applyAll" />
                        <button type="submit" name="apply_all_submit" value="1" class="btn btn-secondary max-sm:w-full" x-on:click.prevent="applyAll">{{ __('post_sale.result.apply_button', ['count' => $items->count()]) }}</button>
                    </div>
                    <p class="field-hint">{{ __('post_sale.result.apply_hint') }}</p>
                </div>
            </section>

            <section class="card">
                <table class="rtable rtable-wide">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('post_sale.result.item') }}</th>
                            <th scope="col">{{ __('post_sale.result.result') }}</th>
                            <th scope="col">{{ __('post_sale.result.position') }}</th>
                            <th scope="col">{{ __('post_sale.result.price') }}</th>
                            <th scope="col">{{ __('post_sale.result.total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $i => $r)
                            @php
                                $item = $r['item'];
                                $rowTotal = '';
                                if ($r['result'] === TenderItemResult::Won->value) {
                                    try {
                                        $rowTotal = Money::format(\App\Support\PostSale\AwardedTotal::cents(\App\Support\BrazilianNumber::parseMoney((string) $r['price']), (string) $item->quantity));
                                    } catch (\App\Support\PostSale\PostSaleException) {
                                    }
                                }
                            @endphp
                            <tr data-row data-quantity="{{ Money::inputTrim((string) $item->quantity) }}" data-locked="{{ $r['locked'] ? '1' : '0' }}">
                                <td data-label="{{ __('post_sale.result.item') }}">
                                    <input type="hidden" name="items[{{ $i }}][uuid]" value="{{ $item->uuid }}">
                                    <span class="flex min-w-0 flex-col">
                                        <span class="font-medium">{{ $item->number }}. {{ $canSeeProducts ? $item->product->name : __('tenders.hidden.product') }}</span>
                                        <span class="text-xs text-ink-muted tabular-nums">{{ $item->formattedQuantity() }} {{ $item->unit }}</span>
                                        @if ($r['locked'])
                                            <span class="mt-1 text-xs text-warning-fg">{{ __('post_sale.result.locked') }}</span>
                                            <span class="text-xs text-ink-muted">{{ __('post_sale.result.price_notice') }}</span>
                                        @endif
                                    </span>
                                </td>
                                <td data-label="{{ __('post_sale.result.result') }}">
                                    <label class="sr-only" for="result-{{ $i }}">{{ __('post_sale.result.result_of', ['number' => $item->number]) }}</label>
                                    @if ($r['locked'])
                                        {{-- Resultado travado pelo empenho: o select é só exibição; o valor segue num campo oculto. --}}
                                        <input type="hidden" name="items[{{ $i }}][result]" value="{{ $r['result'] }}" data-result>
                                        <select x-picker id="result-{{ $i }}" class="input" disabled>
                                            @foreach ($options as $value => $label)
                                                <option value="{{ $value }}" @selected($r['result'] === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <select x-picker id="result-{{ $i }}" name="items[{{ $i }}][result]" class="input" data-result @error("items.{$i}.result") aria-invalid="true" @enderror>
                                            @foreach ($options as $value => $label)
                                                <option value="{{ $value }}" @selected($r['result'] === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                    <x-input-error :name="'items.'.$i.'.result'" />
                                </td>
                                <td data-label="{{ __('post_sale.result.position') }}">
                                    <label class="sr-only" for="position-{{ $i }}">{{ __('post_sale.result.position_of', ['number' => $item->number]) }}</label>
                                    <input id="position-{{ $i }}" name="items[{{ $i }}][position]" type="number" min="1" max="999" inputmode="numeric" value="{{ $r['position'] }}" class="input w-24" data-position
                                           @error("items.{$i}.position") aria-invalid="true" @enderror>
                                    <x-input-error :name="'items.'.$i.'.position'" />
                                </td>
                                <td data-label="{{ __('post_sale.result.price') }}">
                                    <span data-na hidden class="text-sm text-ink-muted">{{ __('post_sale.result.not_applicable') }}</span>
                                    <span data-won-field>
                                        <label class="sr-only" for="price-{{ $i }}">{{ __('post_sale.result.unit_price_of', ['number' => $item->number]) }}</label>
                                        <input id="price-{{ $i }}" name="items[{{ $i }}][awarded_unit_price]" type="text" inputmode="decimal" autocomplete="off" value="{{ $r['price'] }}" class="input w-36 tabular-nums" data-price placeholder="0,00"
                                               @error("items.{$i}.awarded_unit_price") aria-invalid="true" @enderror>
                                        <x-input-error :name="'items.'.$i.'.awarded_unit_price'" />
                                    </span>
                                </td>
                                <td data-label="{{ __('post_sale.result.total') }}" class="tabular-nums">
                                    <span data-total>{{ $rowTotal !== '' ? $rowTotal : ($r['result'] === 'won' ? '—' : __('post_sale.result.not_applicable')) }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="card">
                <div class="card-body flex flex-col gap-2 text-sm">
                    <p class="font-semibold" data-summary>
                        {{ __('tenders.summary.won_of', ['won' => $wonCount, 'total' => $items->count()]) }}@if ($parts !== []) · {{ implode(' · ', $parts) }}@endif · {{ __('post_sale.result.summary_total', ['value' => Money::format($totalCents)]) }}
                    </p>
                    <p class="text-ink-muted"><span class="font-semibold">{{ __('post_sale.result.note_title') }}:</span> <span data-note>{{ trans_choice('post_sale.result.note_text', $wonCount, ['count' => $wonCount]) }}</span> {{ __('post_sale.result.note_detail') }}</p>
                </div>
            </section>

            <x-form-actions>
                <a href="{{ route('tenders.results.show', $tender) }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
                <button type="submit" class="btn btn-primary">{{ __('post_sale.result.save') }}</button>
            </x-form-actions>
        </form>
    @endif
</x-layouts.app>

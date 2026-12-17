@php
    use App\Support\DecimalQuantity;
    use App\Support\Money;
    $name = fn ($item) => $canSeeProducts ? $item->product->name : __('tenders.hidden.product');
@endphp
<x-layouts.app :title="$tender->number.' · '.__('tenders.nav.post_sale')">
    <x-tenders.header :tender="$tender" :company="$company" :informed="$informed" active="post-sale" />
    <x-flash />

    @if ($won->isEmpty())
        {{-- Pós-venda bloqueado (EditalPosVendaBloqueado, Resp09): a explicação vem primeiro. --}}
        <section class="card">
            <div class="card-body flex flex-col gap-3">
                <div class="alert alert-warn flex-col gap-1" role="status">
                    <p class="font-semibold">{{ __('post_sale.blocked.title') }}</p>
                    <p>{{ __('post_sale.blocked.text', ['others' => $tender->items->isEmpty() ? __('post_sale.blocked.no_items') : trans_choice('post_sale.blocked.others', $tender->items->count(), ['count' => $tender->items->count()])]) }}</p>
                </div>
                @can('updateResult', $tender)
                    <div>
                        <a href="{{ route('tenders.results.edit', $tender) }}" class="btn btn-primary max-sm:w-full">{{ __('post_sale.blocked.cta') }}</a>
                    </div>
                @endcan
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h2 class="section-title">{{ __('post_sale.blocked.table_title', ['won' => 0, 'total' => $tender->items->count()]) }}</h2></div>
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('post_sale.flow.item') }}</th>
                        <th scope="col">{{ __('post_sale.flow.awarded') }}</th>
                        <th scope="col">{{ __('post_sale.result.result') }}</th>
                        <th scope="col">{{ __('post_sale.result.position') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tender->items as $item)
                        <tr>
                            <td data-label="{{ __('post_sale.flow.item') }}" class="font-medium">{{ $item->number }}. {{ $name($item) }}</td>
                            <td data-label="{{ __('post_sale.flow.awarded') }}" class="tabular-nums">{{ $item->formattedQuantity() }} {{ $item->unit }}</td>
                            <td data-label="{{ __('post_sale.result.result') }}"><span class="badge {{ $item->result->badgeClass() }}">{{ $item->result->label() }}</span></td>
                            <td data-label="{{ __('post_sale.result.position') }}" class="tabular-nums">{{ $item->position ? $item->position.'º' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @else
        <x-post-sale.stepper :steps="$steps" :show-margin="$see->financials" />
        @canModule(\App\Enums\Module::PostSale, 'export')
            @if ($tender->commitmentNotes->isNotEmpty())
                <div class="flex justify-end">
                    <a href="{{ route('tenders.post-sale.export', $tender) }}" class="btn btn-secondary max-sm:w-full">{{ __('post_sale.export.button') }}</a>
                </div>
            @endif
        @endcanModule

        <section class="card" id="commitments" data-collapsible x-data="collapsible('commitments')" :data-collapsed="isCollapsed()" x-on:post-sale-reveal.window="reveal($event)">
            <div class="card-header">
                <div>
                    <h2 class="section-title">{{ __('post_sale.flow.step_note') }}</h2>
                    <p class="text-sm text-ink-muted">{{ __('post_sale.flow.step_note_hint') }}</p>
                </div>
                @if ($hasRemaining)
                    @canModule(\App\Enums\Module::PostSale, 'create')
                        <a href="{{ route('tenders.commitment-notes.create', $tender) }}" class="btn btn-primary max-sm:w-full">{{ $tender->commitmentNotes->isEmpty() ? __('post_sale.flow.register') : __('post_sale.flow.new') }}</a>
                    @endcanModule
                @endif
                <x-collapse-toggle />
            </div>
            <div class="card-body flex flex-col gap-3">
                <h3 class="text-sm font-semibold">{{ __('post_sale.flow.coverage_title') }}</h3>
            </div>
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('post_sale.flow.item') }}</th>
                        <th scope="col">{{ __('post_sale.flow.awarded') }}</th>
                        <th scope="col">{{ __('post_sale.flow.committed') }}</th>
                        <th scope="col">{{ __('post_sale.flow.remaining') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($won as $item)
                        @php $done = $committed[$item->getKey()] ?? 0; @endphp
                        <tr>
                            <td data-label="{{ __('post_sale.flow.item') }}" class="font-medium">{{ $item->number }}. {{ $name($item) }}</td>
                            <td data-label="{{ __('post_sale.flow.awarded') }}" class="tabular-nums">{{ $item->formattedQuantity() }} {{ $item->unit }}</td>
                            <td data-label="{{ __('post_sale.flow.committed') }}" class="tabular-nums">{{ Money::formatMilli($done) }}</td>
                            <td data-label="{{ __('post_sale.flow.remaining') }}" class="tabular-nums">{{ Money::formatMilli(max(0, $item->wonQuantityMilli() - $done)) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($lost->isNotEmpty())
                <div class="card-body border-t border-line-soft text-sm text-ink-muted">
                    @foreach ($lost as $item)
                        <p>{{ __('post_sale.flow.lost_item', ['number' => $item->number, 'product' => $name($item), 'result' => mb_strtolower($item->result->label()), 'position' => $item->position ? __('post_sale.flow.lost_position', ['position' => $item->position]) : '']) }}</p>
                    @endforeach
                </div>
            @endif
        </section>

        @forelse ($tender->commitmentNotes as $note)
            <section class="card" id="note-{{ $note->uuid }}" data-collapsible x-data="collapsible('note-{{ $note->uuid }}')" :data-collapsed="isCollapsed()" x-on:post-sale-reveal.window="reveal($event)">
                <div class="card-header">
                    <h2 class="section-title">{{ __('post_sale.flow.note_heading', ['number' => $note->number]) }}</h2>
                    <div class="flex flex-wrap gap-2 max-sm:w-full [&>*]:max-sm:flex-1">
                        @if ($note->invoice !== null)
                            <span class="badge badge-neutral self-center">{{ __('post_sale.invoice.locked') }}</span>
                        @endif
                        @canModule(\App\Enums\Module::PostSale, 'update')
                            @if ($note->invoice === null)
                                <a href="{{ route('tenders.commitment-notes.edit', [$tender, $note]) }}" class="btn btn-secondary">{{ __('post_sale.flow.edit') }}<span class="sr-only"> {{ $note->number }}</span></a>
                            @endif
                        @endcanModule
                        @canModule(\App\Enums\Module::PostSale, 'delete')
                            <x-confirm-form :action="route('tenders.commitment-notes.destroy', [$tender, $note])" method="DELETE" :confirm="__('post_sale.flow.confirm_delete', ['number' => $note->number])">
                                <button type="submit" class="btn btn-secondary w-full text-danger-fg">{{ __('post_sale.flow.delete') }}<span class="sr-only"> {{ $note->number }}</span></button>
                            </x-confirm-form>
                        @endcanModule
                    </div>
                    <x-collapse-toggle />
                </div>
                <dl class="card-body data-list">
                    <div><dt>{{ __('post_sale.note.number') }}</dt><dd>{{ $note->number }}</dd></div>
                    <div><dt>{{ __('post_sale.flow.note_date') }}</dt><dd class="tabular-nums">{{ $note->issued_at->format(__('app.formats.date')) }}</dd></div>
                    <div><dt>{{ __('post_sale.flow.note_amount') }}</dt><dd class="tabular-nums font-semibold">{{ Money::format(Money::toCents((string) $note->amount)) }}</dd></div>
                </dl>
                <x-post-sale.attachment :tender="$tender" :note="$note" kind="note" />
                <table class="rtable">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('post_sale.flow.item') }}</th>
                            <th scope="col">{{ __('post_sale.flow.quantity') }}</th>
                            <th scope="col">{{ __('post_sale.flow.unit_price') }}</th>
                            <th scope="col">{{ __('post_sale.flow.total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($note->items as $line)
                            @php $item = $tender->items->firstWhere('id', $line->tender_item_id); @endphp
                            <tr>
                                <td data-label="{{ __('post_sale.flow.item') }}" class="font-medium">{{ $item->number }}. {{ $name($item) }}</td>
                                <td data-label="{{ __('post_sale.flow.quantity') }}" class="tabular-nums">{{ \App\Models\TenderItem::formatQuantity((string) $line->quantity) }} {{ $item->unit }}</td>
                                <td data-label="{{ __('post_sale.flow.unit_price') }}" class="tabular-nums">{{ Money::format(Money::toCents((string) $line->unit_price)) }}</td>
                                <td data-label="{{ __('post_sale.flow.total') }}" class="tabular-nums">{{ $line->formattedSale() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row" colspan="3" class="px-4 py-3 text-left text-sm font-semibold max-sm:hidden">{{ __('post_sale.flow.note_total') }}</th>
                            <td data-label="{{ __('post_sale.flow.note_total') }}" class="tabular-nums px-4 py-3 text-sm font-semibold max-sm:grid max-sm:grid-cols-[minmax(0,7.5rem)_minmax(0,1fr)] max-sm:gap-3">
                                <span class="sm:hidden text-xs text-ink-muted">{{ __('post_sale.flow.note_total') }}</span>
                                <span>{{ Money::format(Money::toCents((string) $note->amount)) }}</span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </section>
        @empty
            <section class="card">
                <x-empty-state :title="__('post_sale.flow.empty_title')" :text="__('post_sale.flow.empty_text')" icon="tenders">
                    @canModule(\App\Enums\Module::PostSale, 'create')
                        <a href="{{ route('tenders.commitment-notes.create', $tender) }}" class="btn btn-primary mt-2">{{ __('post_sale.flow.register') }}</a>
                    @endcanModule
                </x-empty-state>
            </section>
        @endforelse

        @if (! $hasRemaining && $tender->commitmentNotes->isNotEmpty())
            <p class="text-sm text-ink-muted">{{ __('post_sale.flow.all_committed') }}</p>
        @endif

        @if ($tender->commitmentNotes->isNotEmpty())
            @php $lines = $tender->commitmentNotes->flatMap(fn ($n) => $n->items->map(fn ($l) => [$n, $l])); @endphp
            @include('post-sale._purchases')
            @include('post-sale._invoices')
            @if ($see->financials)
                @include('post-sale._margins')
            @endif
        @endif
    @endif
</x-layouts.app>

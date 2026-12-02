@php
    use App\Enums\TenderItemResult;
    use App\Support\CompanyClock;
    use App\Support\Money;
    $won = $tender->items->filter->isWon();
    $totalCents = $won->sum(fn ($i) => $i->awarded_total === null ? 0 : Money::toCents((string) $i->awarded_total));
    $counts = $tender->items->countBy(fn ($i) => $i->result->value);
    $parts = [];
    foreach (TenderItemResult::informed() as $result) {
        if ($result !== TenderItemResult::Won && ($counts[$result->value] ?? 0) > 0) {
            $parts[] = trans_choice('tenders.result_summary.'.$result->value, $counts[$result->value], ['count' => $counts[$result->value]]);
        }
    }
    $pendingCount = $counts[TenderItemResult::Pending->value] ?? 0;
@endphp
<x-layouts.app :title="$tender->number.' · '.__('tenders.nav.result')">
    <x-tenders.header :tender="$tender" :company="$company" :informed="$informed" active="result" />
    <x-flash />

    @if ($pendingCount > 0)
        <div class="alert alert-warn flex-wrap items-center justify-between" role="status">
            <p>{{ trans_choice('post_sale.result.pending_band', $pendingCount, ['count' => $pendingCount]) }}</p>
            @can('updateResult', $tender)
                <a href="{{ route('tenders.results.edit', $tender) }}" class="btn btn-primary">{{ __('post_sale.result.inform') }}</a>
            @endcan
        </div>
    @endif

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="section-title">{{ __('post_sale.result.tab_title') }}</h2>
                <p class="text-sm text-ink-muted">
                    {{ __('tenders.summary.won_of', ['won' => $won->count(), 'total' => $tender->items->count()]) }}@if ($parts !== []) · {{ implode(' · ', $parts) }}@endif
                    @if ($won->isNotEmpty()) · {{ __('post_sale.result.summary_total', ['value' => Money::format($totalCents)]) }}@endif
                </p>
            </div>
            @can('updateResult', $tender)
                <a href="{{ route('tenders.results.edit', $tender) }}" class="btn btn-secondary max-sm:w-full">{{ __('post_sale.result.correct') }}</a>
            @endcan
        </div>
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
                @foreach ($tender->items as $item)
                    <tr>
                        <td data-label="{{ __('post_sale.result.item') }}">
                            <span class="flex min-w-0 flex-col">
                                <span class="font-medium">{{ $item->number }}. {{ $canSeeProducts ? $item->product->name : __('tenders.hidden.product') }}</span>
                                <span class="text-xs text-ink-muted tabular-nums">{{ $item->formattedQuantity() }} {{ $item->unit }}</span>
                            </span>
                        </td>
                        <td data-label="{{ __('post_sale.result.result') }}"><span class="badge {{ $item->result->badgeClass() }}">{{ $item->result->label() }}</span></td>
                        <td data-label="{{ __('post_sale.result.position') }}" class="tabular-nums">{{ $item->position ? $item->position.'º' : '—' }}</td>
                        <td data-label="{{ __('post_sale.result.price') }}" class="tabular-nums">{{ $item->awarded_unit_price !== null ? Money::format(Money::toCents((string) $item->awarded_unit_price)) : '—' }}</td>
                        <td data-label="{{ __('post_sale.result.total') }}" class="tabular-nums">{{ $item->awarded_total !== null ? Money::format(Money::toCents((string) $item->awarded_total)) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('post_sale.history.title') }}</h2></div>
        @if ($history->isEmpty())
            <p class="card-body text-sm text-ink-muted">{{ __('post_sale.history.empty') }}</p>
        @else
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('post_sale.history.when') }}</th>
                        <th scope="col">{{ __('post_sale.history.event') }}</th>
                        <th scope="col">{{ __('post_sale.history.by') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($history as $log)
                        @php
                            $meta = $log->meta ?? [];
                            $statusLabel = fn ($value) => $value ? __('tenders.status.'.$value) : null;
                            $event = match ($log->action) {
                                'tenders.created' => __('post_sale.history.created'),
                                'tenders.results_informed' => trans_choice('post_sale.history.results_informed', count($meta['items'] ?? []), ['count' => count($meta['items'] ?? [])]),
                                default => ($meta['from'] ?? null)
                                    ? __('post_sale.history.status_changed', ['from' => $statusLabel($meta['from']), 'to' => $statusLabel($meta['to'] ?? null)])
                                    : __('post_sale.history.status_new', ['to' => $statusLabel($meta['to'] ?? null)]),
                            };
                        @endphp
                        <tr>
                            <td data-label="{{ __('post_sale.history.when') }}" class="whitespace-nowrap tabular-nums">{{ CompanyClock::toLocal($log->created_at, $company)->format(__('app.formats.datetime')) }}</td>
                            <td data-label="{{ __('post_sale.history.event') }}">{{ $event }}</td>
                            <td data-label="{{ __('post_sale.history.by') }}">{{ $log->user?->name ?? __('post_sale.history.system') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-layouts.app>

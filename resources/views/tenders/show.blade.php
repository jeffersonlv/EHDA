@php
    use App\Enums\Module;
    use App\Enums\TenderItemResult;
    $local = $tender->localSessionAt($company);
    $total = $tender->items->count();
    $linked = $tender->documents->count() + $tender->generalDocuments->count();
@endphp
<x-layouts.app :title="$tender->number">
    <x-tenders.header :tender="$tender" :company="$company" :informed="$informed" active="data" />

    @if ($pncpUrl = \App\Services\PublicNotices\PublicNoticeImport::pncpUrl($tender->pncp_control_number))
        <p class="text-sm mb-4">
            {{ __('tenders.pncp_origin') }}:
            <a href="{{ $pncpUrl }}" target="_blank" rel="noopener noreferrer" class="link">{{ __('tenders.pncp_open') }}</a>
        </p>
    @endif

    @if ($kanbanCards->isNotEmpty())
        <section class="card mb-5" aria-labelledby="tender-kanban-title">
            <div class="card-header">
                <h2 id="tender-kanban-title" class="section-title">{{ __('kanban.cards.tender_section') }}</h2>
            </div>
            <ul class="card-body flex flex-col gap-2">
                @foreach ($kanbanCards as $kanbanCard)
                    <li class="flex flex-wrap items-center gap-2 text-sm">
                        <a href="{{ route('kanban.cards.show', [$kanbanCard->board, $kanbanCard]) }}" class="link break-words">{{ $kanbanCard->title }}</a>
                        <span class="text-ink-muted">{{ $kanbanCard->board->name }} · {{ $kanbanCard->column->name }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="flex min-w-0 flex-col gap-5">
            <section class="card">
                <div class="card-body flex flex-wrap gap-2">
                    <a class="btn btn-secondary max-sm:w-full" href="{{ \App\Services\Tenders\TenderCalendar::googleUrl($tender) }}" target="_blank" rel="noopener noreferrer">{{ __('tenders.calendar.google') }}</a>
                    <a class="btn btn-secondary max-sm:w-full" href="{{ route('tenders.calendar', $tender) }}">{{ __('tenders.calendar.ics') }}</a>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="section-title">{{ __('tenders.show.data') }}</h2></div>
                <dl class="card-body data-list">
                    @if ($canSeePublicBodies)
                        <div><dt>{{ __('tenders.show.public_body') }}</dt><dd>{{ $tender->publicBody->name }}</dd></div>
                    @else
                        <div><dt>{{ __('tenders.show.public_body') }}</dt><dd class="text-ink-muted">{{ __('tenders.hidden.public_body') }}</dd></div>
                    @endif
                    <div><dt>{{ __('tenders.show.number') }}</dt><dd>{{ $tender->number }}</dd></div>
                    <div><dt>{{ __('tenders.show.uasg') }}</dt><dd class="tabular-nums">{{ $tender->uasg }}</dd></div>
                    <div><dt>{{ __('tenders.show.session') }}</dt><dd class="tabular-nums">{{ __('tenders.show.session_value', ['date' => $local->format(__('app.formats.date')), 'time' => $local->format('H:i')]) }}</dd></div>
                    <div><dt>{{ __('tenders.show.portal') }}</dt><dd>{{ $tender->portal ?? __('app.common.none') }}</dd></div>
                    <div><dt>{{ __('tenders.show.result') }}</dt><dd>{{ __('tenders.summary.informed_short', ['informed' => $informed, 'total' => $total]) }}</dd></div>
                    <div><dt>{{ __('tenders.show.created_by') }}</dt><dd>{{ __('tenders.registered_by', ['name' => $tender->creator?->name ?? __('tenders.unknown_user'), 'date' => $tender->created_at->copy()->setTimezone($company->timezone())->format(__('app.formats.date'))]) }}</dd></div>
                    @if ($tender->object)
                        <div class="sm:col-span-2"><dt>{{ __('tenders.fields.object') }}</dt><dd class="whitespace-pre-line">{{ $tender->object }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="card" id="items">
                <div class="card-header">
                    <div>
                        <h2 class="section-title">{{ __('tenders.items.title', ['count' => $total]) }}</h2>
                        <p class="text-sm text-ink-muted">{{ __('tenders.items.hint') }}</p>
                    </div>
                    @if ($canSeeProducts && auth()->user()->can('update', $tender))
                        <a href="{{ route('tenders.edit', $tender) }}#items" class="btn btn-secondary max-sm:w-full">+ {{ __('tenders.items.add') }}</a>
                    @endif
                </div>
                <table class="rtable rtable-wide">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('tenders.items.number') }}</th>
                            <th scope="col">{{ __('tenders.items.product') }}</th>
                            <th scope="col">{{ __('tenders.items.quantity') }}</th>
                            <th scope="col">{{ __('tenders.items.result') }}</th>
                            @if ($canSimulate)
                                <th scope="col"><span class="sr-only">{{ __('tenders.items.simulate') }}</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tender->items as $item)
                            <tr>
                                <td data-label="{{ __('tenders.items.number') }}" class="tabular-nums font-semibold">{{ $item->number }}</td>
                                <td data-label="{{ __('tenders.items.product') }}">
                                    @if ($canSeeProducts)
                                        <span class="flex min-w-0 flex-col">
                                            <span class="font-medium">{{ $item->product->name }}</span>
                                            <span class="text-xs text-ink-muted">{{ $item->product->type->label() }}</span>
                                        </span>
                                    @else
                                        <span class="text-ink-muted">{{ __('tenders.hidden.product') }}</span>
                                    @endif
                                </td>
                                <td data-label="{{ __('tenders.items.quantity') }}" class="whitespace-nowrap tabular-nums">{{ $item->formattedQuantity() }} {{ $item->unit }}@if ($item->reference_price !== null)<span class="block text-xs text-ink-muted">{{ __('tenders.items.reference_short', ['value' => \App\Support\Money::format(\App\Support\Money::toCents((string) $item->reference_price))]) }}</span>@endif</td>
                                <td data-label="{{ __('tenders.items.result') }}">
                                    <span class="flex min-w-0 flex-col items-start gap-1">
                                        <span class="badge {{ $item->result->badgeClass() }}">{{ $item->result->label() }}</span>
                                        @if ($item->result === TenderItemResult::Pending)
                                            <span class="text-xs text-ink-muted">{{ __('tenders.items.pending_hint') }}</span>
                                        @elseif ($item->position)
                                            <span class="text-xs text-ink-muted">{{ __('tenders.items.position', ['position' => $item->position]) }}</span>
                                        @endif
                                    </span>
                                </td>
                                @if ($canSimulate)
                                    <td data-label="{{ __('tenders.items.simulate') }}" class="cell-actions">
                                        <span class="flex min-w-0 flex-col items-start gap-1 sm:items-end">
                                            <a href="{{ route('price-simulations.index', ['tender_item' => $item->uuid]) }}" class="btn btn-secondary">{{ __('tenders.items.simulate') }}<span class="sr-only"> {{ __('tenders.items.number') }} {{ $item->number }}</span></a>
                                            @if (($simulations[$item->uuid] ?? 0) > 0)
                                                <a href="{{ route('price-simulations.saved', ['tender' => $tender->uuid]) }}" class="link text-xs">{{ __('tenders.items.simulations', ['count' => $simulations[$item->uuid]]) }}</a>
                                            @endif
                                        </span>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        </div>

        <aside class="card h-fit" aria-labelledby="summary-title">
            <div class="card-header"><h2 id="summary-title" class="section-title">{{ __('tenders.show.summary') }}</h2></div>
            <dl class="card-body flex flex-col gap-4 text-sm">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('tenders.show.result') }}</dt>
                    <dd class="mt-1">{{ __('tenders.summary.informed_short', ['informed' => $informed, 'total' => $total]) }}</dd>
                </div>
                @if ($canSimulate)
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('tenders.items.simulations_title') }}</dt>
                        <dd class="mt-1"><a href="{{ route('price-simulations.saved', ['tender' => $tender->uuid]) }}" class="link link-touch">{{ trans_choice('tenders.items.simulations', (int) $simulations->sum(), ['count' => (int) $simulations->sum()]) }}</a></dd>
                    </div>
                @endif
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('tenders.show.documents') }}</dt>
                    <dd class="mt-1">
                        <a href="{{ route('tenders.documents.index', $tender) }}" class="link link-touch">{{ trans_choice('tenders.show.documents_value', $linked, ['count' => $linked]) }}</a>
                        @if ($alerts->isNotEmpty() && $tender->status === \App\Enums\TenderStatus::Scheduled)
                            · <span class="font-semibold text-danger-fg">{{ trans_choice('tenders.show.documents_alert', $alerts->count(), ['count' => $alerts->count()]) }}</span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('tenders.show.clarifications') }}</dt>
                    <dd class="mt-1"><a href="{{ route('tenders.clarifications', $tender) }}" class="link link-touch">{{ $tender->clarification ? __('tenders.show.clarifications_set') : __('tenders.show.clarifications_none') }}</a></dd>
                </div>
            </dl>
        </aside>
    </div>
</x-layouts.app>

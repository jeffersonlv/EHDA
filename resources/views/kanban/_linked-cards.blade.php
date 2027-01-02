@if ($kanbanCards->isNotEmpty())
    <section class="card mb-5" aria-labelledby="linked-kanban-title">
        <div class="card-header">
            <h2 id="linked-kanban-title" class="section-title">{{ __('kanban.cards.tender_section') }}</h2>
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

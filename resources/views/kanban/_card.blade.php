@php
    $overdue = $card->isOverdue($today);
    $total = (int) $card->subtasks_count;
    $done = (int) $card->subtasks_done_count;
@endphp
<li class="kanban-card" data-kanban-card="{{ $card->uuid }}" @if ($canMove) draggable="true" data-move-url="{{ route('kanban.cards.move', [$board, $card]) }}" @endif>
    @if ($card->color)
        <span class="-mx-3 -mt-3 h-1.5 rounded-t-md {{ $card->color->bgClass() }}" aria-hidden="true"></span>
        <span class="sr-only">{{ __('kanban.cards.color') }}: {{ $card->color->label() }}</span>
    @endif
    @if ($canMove && $board->columns->count() > 1)
        <details class="kanban-move absolute right-1 top-1 z-10">
            <summary class="kanban-move-button" aria-label="{{ __('kanban.cards.move_to', ['title' => $card->title]) }}" title="{{ __('kanban.cards.move') }}">
                <svg viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true"><path d="M5 4 2 7l3 3V8h6V6H5V4Zm10 12 3-3-3-3v2H8v2h7v2Z"/></svg>
            </summary>
            <ul class="kanban-move-menu" role="list">
                @foreach ($board->columns as $target)
                    @if ($target->id !== $card->kanban_column_id)
                        <li>
                            <form method="POST" action="{{ route('kanban.cards.move', [$board, $card]) }}">
                                @csrf
                                <input type="hidden" name="column" value="{{ $target->uuid }}">
                                <input type="hidden" name="from" value="board">
                                <button type="submit" class="kanban-move-option">{{ $target->name }}</button>
                            </form>
                        </li>
                    @endif
                @endforeach
            </ul>
        </details>
    @endif
    <a href="{{ route('kanban.cards.show', [$board, $card]) }}" draggable="false" class="break-words pr-8 text-sm font-semibold after:absolute after:inset-0 {{ $card->done_at ? 'text-ink-muted line-through' : 'text-ink' }}">{{ $card->title }}</a>

    @if ($card->priority !== App\Enums\KanbanPriority::None || $card->due_date)
        <p class="flex flex-wrap gap-1.5">
            @if ($card->priority !== App\Enums\KanbanPriority::None)
                <span class="badge {{ $card->priority->badgeClass() }}">{{ $card->priority->label() }}</span>
            @endif
            @if ($card->due_date)
                <span class="badge {{ $overdue ? 'badge-danger' : 'badge-neutral' }}">{{ __($overdue ? 'kanban.cards.overdue' : 'kanban.cards.due', ['date' => $card->due_date->format('d/m/Y')]) }}</span>
            @endif
        </p>
    @endif

    @if ($card->tender && auth()->user()->can('view', $card->tender))
        <p><span class="badge badge-neutral">{{ __('kanban.cards.tender_badge', ['number' => $card->tender->number]) }}</span></p>
    @endif
    @if ($total > 0)
        <p class="flex items-center gap-2 text-xs text-ink-muted">
            <span class="tabular-nums">{{ __('kanban.cards.subtasks_progress', ['done' => $done, 'total' => $total]) }}</span>
            <progress class="kanban-progress" max="{{ $total }}" value="{{ $done }}"></progress>
        </p>
        <ul class="flex flex-col gap-1">
            @foreach ($card->subtasks as $subtask)
                <li class="relative z-10 flex items-center gap-2 text-sm">
                    @if ($canMove)
                        <form method="POST" action="{{ route('kanban.subtasks.toggle', [$board, $card, $subtask]) }}" class="shrink-0">
                            @csrf
                            <input type="hidden" name="from" value="board">
                            <button type="submit" class="kanban-check-sm" role="checkbox" aria-checked="{{ $subtask->done_at ? 'true' : 'false' }}" aria-label="{{ __($subtask->done_at ? 'kanban.subtasks.uncheck' : 'kanban.subtasks.check', ['title' => $subtask->title]) }}"></button>
                        </form>
                    @else
                        <span class="kanban-check-sm {{ $subtask->done_at ? 'kanban-check-sm-done' : '' }}" aria-hidden="true"></span>
                    @endif
                    <span class="min-w-0 break-words {{ $subtask->done_at ? 'text-ink-muted line-through' : 'text-ink' }}">{{ $subtask->title }}</span>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($card->assignees->isNotEmpty())
        <p class="break-words text-xs text-ink-muted">{{ $card->assignees->pluck('name')->join(', ') }}</p>
    @endif
</li>

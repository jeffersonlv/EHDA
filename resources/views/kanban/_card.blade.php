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
    <a href="{{ route('kanban.cards.show', [$board, $card]) }}" draggable="false" class="break-words text-sm font-semibold after:absolute after:inset-0 {{ $card->done_at ? 'text-ink-muted line-through' : 'text-ink' }}">{{ $card->title }}</a>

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

    @if ($total > 0)
        <p class="flex items-center gap-2 text-xs text-ink-muted">
            <span class="tabular-nums">{{ __('kanban.cards.subtasks_progress', ['done' => $done, 'total' => $total]) }}</span>
            <progress class="kanban-progress" max="{{ $total }}" value="{{ $done }}"></progress>
        </p>
    @endif
    @if ($card->assignees->isNotEmpty())
        <p class="break-words text-xs text-ink-muted">{{ $card->assignees->pluck('name')->join(', ') }}</p>
    @endif
</li>

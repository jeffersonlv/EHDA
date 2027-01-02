@php $overdue = $card->isOverdue($today); @endphp
<li class="kanban-card" data-kanban-card="{{ $card->uuid }}" @if ($canMove) draggable="true" data-move-url="{{ route('kanban.cards.move', [$board, $card]) }}" @endif>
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

    @if ($card->subtasks_count > 0)
        <p class="text-xs text-ink-muted">{{ __('kanban.cards.subtasks_progress', ['done' => $card->subtasks_done_count, 'total' => $card->subtasks_count]) }}</p>
    @endif
    @if ($card->assignees->isNotEmpty())
        <p class="break-words text-xs text-ink-muted">{{ $card->assignees->pluck('name')->join(', ') }}</p>
    @endif
</li>

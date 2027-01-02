<x-layouts.app :title="__('kanban.title')">
    <x-page-header help="kanban" :title="__('kanban.title')" :subtitle="__('kanban.subtitle')">
        @can('create', App\Models\KanbanBoard::class)
            <x-slot:actions>
                <a href="{{ route('kanban.create') }}" class="btn btn-primary">{{ __('kanban.new_board') }}</a>
            </x-slot:actions>
        @endcan
    </x-page-header>

    @if ($boards->isEmpty())
        <section class="card">
            <x-empty-state icon="kanban" :title="__('kanban.empty')" :text="__('kanban.empty_hint')" />
        </section>
    @else
        <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($boards as $board)
                <li class="card card-body relative flex flex-col gap-2 hover:border-line-strong">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="section-title min-w-0 break-words">
                            <a href="{{ route('kanban.show', $board) }}" class="after:absolute after:inset-0">{{ $board->name }}</a>
                        </h2>
                        @if ($board->is_private)
                            <span class="badge badge-neutral">{{ __('kanban.private') }}</span>
                        @endif
                    </div>
                    @if ($board->description)
                        <p class="break-words text-sm text-ink-muted">{{ $board->description }}</p>
                    @endif
                    <p class="mt-auto flex flex-wrap items-center gap-2 text-sm">
                        {{ trans_choice('kanban.open_cards', $board->open_count, ['count' => $board->open_count]) }}
                        @if ($board->overdue_count > 0)
                            <span class="badge badge-danger">{{ trans_choice('kanban.overdue_cards', $board->overdue_count, ['count' => $board->overdue_count]) }}</span>
                        @endif
                    </p>
                    @if ($board->creator)
                        <p class="text-xs text-ink-muted">{{ __('kanban.created_by', ['name' => $board->creator->name]) }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.app>

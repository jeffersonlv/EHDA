@php
    $canMove = auth()->user()->can('updateContent', $board);
    $canAdd = auth()->user()->can('addCards', $board);
@endphp
<x-layouts.app :title="$board->name">
    <x-page-header help="kanban_board" :title="$board->name" :subtitle="$board->description" :breadcrumbs="[['label' => __('kanban.title'), 'url' => route('kanban.index')], ['label' => $board->name]]">
        <x-slot:actions>
            <a href="{{ route('kanban.activity', $board) }}" class="btn btn-secondary">{{ __('kanban.activity.title') }}</a>
            @if ($canMove)
                <a href="{{ route('kanban.columns.index', $board) }}" class="btn btn-secondary">{{ __('kanban.columns.title') }}</a>
            @endif
            @can('update', $board)
                <a href="{{ route('kanban.edit', $board) }}" class="btn btn-secondary">{{ __('kanban.board.edit') }}</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap items-center gap-3">
        <nav class="seg" aria-label="{{ __('kanban.cards.assignees') }}">
            <a href="{{ route('kanban.show', $board) }}" @if (! $mine) aria-current="page" @endif>{{ __('kanban.board.everyone') }}</a>
            <a href="{{ route('kanban.show', [$board, 'mine' => 1]) }}" @if ($mine) aria-current="page" @endif>{{ __('kanban.board.mine') }}</a>
        </nav>
        @if ($board->is_private)
            <span class="badge badge-neutral">{{ __('kanban.private') }}</span>
        @endif
        @if ($canMove)
            <p class="text-xs text-ink-muted max-lg:hidden">{{ __('kanban.board.drag_hint') }}</p>
        @endif
    </div>

    @if ($board->columns->isEmpty())
        <section class="card">
            <x-empty-state icon="kanban" :title="__('kanban.columns.empty')" />
        </section>
    @else
        <p class="sr-only" role="status" data-kanban-status></p>
        <p class="alert alert-err" role="alert" data-kanban-error hidden>{{ __('kanban.board.move_error') }}</p>
        <div class="kanban" tabindex="0" role="region" aria-label="{{ __('kanban.board.scroll') }}" data-kanban="{{ $board->uuid }}" data-moved="{{ __('kanban.board.moved') }}">
            @foreach ($board->columns as $column)
                @include('kanban._column')
            @endforeach
        </div>
    @endif
</x-layouts.app>

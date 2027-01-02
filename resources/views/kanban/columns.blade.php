<x-layouts.app :title="__('kanban.columns.title')">
    <x-page-header help="kanban_columns" :title="__('kanban.columns.title')" :subtitle="__('kanban.columns.subtitle', ['board' => $board->name])" :breadcrumbs="[['label' => __('kanban.title'), 'url' => route('kanban.index')], ['label' => $board->name, 'url' => route('kanban.show', $board)], ['label' => __('kanban.columns.title')]]">
        <x-slot:actions>
            <a href="{{ route('kanban.columns.create', $board) }}" class="btn btn-primary">{{ __('kanban.columns.new') }}</a>
        </x-slot:actions>
    </x-page-header>

    <section class="card">
        @if ($columns->isEmpty())
            <x-empty-state icon="kanban" :title="__('kanban.columns.empty')" />
        @else
            <table class="rtable rtable-wide">
                <thead>
                    <tr>
                        <th scope="col">{{ __('kanban.columns.name') }}</th>
                        <th scope="col">{{ __('kanban.columns.cards') }}</th>
                        <th scope="col">{{ __('kanban.columns.limit') }}</th>
                        <th scope="col"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($columns as $column)
                        <tr>
                            <td data-label="{{ __('kanban.columns.name') }}" class="cell-main">
                                <span class="flex flex-wrap items-center gap-2"><strong class="font-semibold">{{ $column->name }}</strong>
                                    @if ($column->is_done)
                                        <span class="badge badge-success">{{ __('kanban.columns.done') }}</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="{{ __('kanban.columns.cards') }}" class="tabular-nums">{{ $column->cards_count }}</td>
                            <td data-label="{{ __('kanban.columns.limit') }}" class="tabular-nums">{{ $column->card_limit ?? __('kanban.columns.no_limit') }}</td>
                            <td class="cell-actions">
                                <x-row-actions :edit-url="route('kanban.columns.edit', [$board, $column])" :delete-url="auth()->user()->can('delete', $board) ? route('kanban.columns.destroy', [$board, $column]) : null" :confirm="__('kanban.columns.delete_confirm', ['name' => $column->name])" :name="$column->name">
                                    @foreach (['left' => '←', 'right' => '→'] as $direction => $arrow)
                                        <form method="POST" action="{{ route('kanban.columns.shift', [$board, $column]) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                            <button type="submit" class="btn btn-secondary" aria-label="{{ __("kanban.columns.{$direction}") }}: {{ $column->name }}" title="{{ __("kanban.columns.{$direction}") }}" @disabled($direction === 'left' ? $loop->parent->first : $loop->parent->last)>{{ $arrow }}</button>
                                        </form>
                                    @endforeach
                                </x-row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-layouts.app>

<section class="card" aria-labelledby="subtasks-title">
    <div class="card-header">
        <h2 id="subtasks-title" class="section-title">{{ __('kanban.subtasks.title') }}</h2>
    </div>
    <div class="card-body flex flex-col gap-3">
        @if ($card->subtasks->isEmpty())
            <p class="text-sm text-ink-muted">{{ __('kanban.subtasks.empty') }}</p>
        @else
            <ul class="flex flex-col gap-1">
                @foreach ($card->subtasks as $subtask)
                    <li class="flex items-center gap-3">
                        <form method="POST" action="{{ route('kanban.subtasks.toggle', [$board, $card, $subtask]) }}">
                            @csrf
                            <button type="submit" class="kanban-check" role="checkbox" aria-checked="{{ $subtask->done_at ? 'true' : 'false' }}" aria-label="{{ __($subtask->done_at ? 'kanban.subtasks.uncheck' : 'kanban.subtasks.check', ['title' => $subtask->title]) }}" @disabled(! $canSave)></button>
                        </form>
                        <span class="min-w-0 flex-1 break-words text-sm {{ $subtask->done_at ? 'text-ink-muted line-through' : '' }}">{{ $subtask->title }}</span>
                        @if ($canSave)
                            <form method="POST" action="{{ route('kanban.subtasks.destroy', [$board, $card, $subtask]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-secondary" aria-label="{{ __('kanban.subtasks.remove', ['title' => $subtask->title]) }}">{{ __('app.actions.remove') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($canSave)
            <form method="POST" action="{{ route('kanban.subtasks.store', [$board, $card]) }}" class="flex flex-wrap items-end gap-2" novalidate>
                @csrf
                <x-form.input name="subtask_title" class="min-w-[12rem] flex-1" :label="__('kanban.subtasks.new')" :value="old('subtask_title')" required maxlength="200" autocomplete="off" />
                <button type="submit" class="btn btn-secondary">{{ __('app.actions.add') }}</button>
            </form>
        @endif
    </div>
</section>

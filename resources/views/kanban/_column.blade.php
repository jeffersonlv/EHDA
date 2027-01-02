@php $failed = old('column') === $column->uuid; @endphp
<section class="kanban-column {{ $column->tone->borderClass() }}" aria-labelledby="column-{{ $column->uuid }}" data-kanban-column="{{ $column->uuid }}" data-limit="{{ $column->card_limit }}">
    <header class="flex items-start justify-between gap-2 px-3 pt-3">
        <h2 id="column-{{ $column->uuid }}" class="min-w-0 break-words text-sm font-semibold">{{ $column->name }}</h2>
        <span class="text-xs font-semibold tabular-nums text-ink-muted"><span data-kanban-count>{{ $column->cards->count() }}</span>@if ($column->card_limit)/{{ $column->card_limit }}@endif</span>
    </header>
    @if ($column->card_limit)
        <p class="px-3 pt-1" data-kanban-over @if (! $column->isOverLimit($column->cards->count())) hidden @endif>
            <span class="badge badge-warning">{{ __('kanban.columns.over_limit') }}</span>
        </p>
    @endif

    <ol class="kanban-list" data-kanban-list>
        @foreach ($column->cards as $card)
            @include('kanban._card')
        @endforeach
    </ol>

    @if ($canAdd)
        <form method="POST" action="{{ route('kanban.cards.store', $board) }}" class="border-t border-line p-2" novalidate>
            @csrf
            <input type="hidden" name="column" value="{{ $column->uuid }}">
            <div class="flex gap-2">
                <input name="title" type="text" maxlength="200" required autocomplete="off" class="input mt-0 min-w-0" value="{{ $failed ? old('title') : '' }}"
                       placeholder="{{ __('kanban.cards.new_placeholder') }}" aria-label="{{ __('kanban.cards.new', ['column' => $column->name]) }}"
                       @if ($failed && $errors->has('title')) aria-invalid="true" @endif>
                <button type="submit" class="btn btn-secondary shrink-0">{{ __('app.actions.add') }}</button>
            </div>
            @if ($failed)
                <x-input-error name="title" />
            @endif
        </form>
    @endif
</section>

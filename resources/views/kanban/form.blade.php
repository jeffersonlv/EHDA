@php
    $editing = $board->exists;
    $title = $editing ? __('kanban.board.edit') : __('kanban.new_board');
    $private = (bool) old('is_private', $board->is_private);
    $selected = old('members', $editing ? $board->members->pluck('uuid')->all() : []);
    $back = $editing ? route('kanban.show', $board) : route('kanban.index');
@endphp
<x-layouts.app :title="$title">
    <x-page-header help="kanban_form" :title="$title" :subtitle="$editing ? $board->name : __('app.common.required_hint')" />

    <form method="POST" action="{{ $editing ? route('kanban.update', $board) : route('kanban.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card card-body form-grid">
            <x-form.input name="name" class="span-full" :label="__('kanban.board.name')" :value="old('name', $board->name)" required maxlength="100" />
            <x-form.textarea name="description" class="span-full" :label="__('kanban.board.description')" :value="old('description', $board->description)" rows="2" maxlength="500" />
        </section>

        <section class="card card-body flex flex-col gap-4">
            <fieldset class="min-w-0">
                <legend class="field-label">{{ __('kanban.board.privacy') }}</legend>
                @foreach (['0' => 'open', '1' => 'private'] as $value => $key)
                    <label class="mt-2 flex min-h-touch items-start gap-2 text-sm">
                        <input type="radio" name="is_private" value="{{ $value }}" class="mt-0.5 h-[1.125rem] w-[1.125rem] shrink-0 accent-brand-600" @checked($private === (bool) $value)>
                        <span>{{ __("kanban.board.{$key}") }}<span class="block text-xs text-ink-muted">{{ __("kanban.board.{$key}_hint") }}</span></span>
                    </label>
                @endforeach
                <x-input-error name="is_private" />
            </fieldset>

            @if ($people->isNotEmpty())
                <fieldset class="min-w-0">
                    <legend class="field-label">{{ __('kanban.board.members') }}</legend>
                    <p class="field-hint">{{ __('kanban.board.members_hint') }}</p>
                    @include('kanban._people', ['name' => 'members[]', 'people' => $people, 'selected' => $selected, 'disabled' => false])
                    <x-input-error name="members.*" />
                </fieldset>
            @endif
        </section>

        <x-form-actions>
            <a href="{{ $back }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ __('app.actions.save') }}</button>
        </x-form-actions>
    </form>

    @if ($editing)
        @can('delete', $board)
            <x-confirm-form :action="route('kanban.destroy', $board)" method="DELETE" :confirm="trans_choice('kanban.board.delete_confirm', $board->cards_count, ['name' => $board->name, 'count' => $board->cards_count])">
                <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('kanban.board.delete') }}</button>
            </x-confirm-form>
        @endcan
    @endif
</x-layouts.app>

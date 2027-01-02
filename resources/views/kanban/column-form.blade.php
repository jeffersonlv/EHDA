@php
    $editing = $column->exists;
    $title = $editing ? __('kanban.columns.edit') : __('kanban.columns.new');
@endphp
<x-layouts.app :title="$title">
    <x-page-header help="kanban_columns" :title="$title" :subtitle="$board->name" />

    <form method="POST" action="{{ $editing ? route('kanban.columns.update', [$board, $column]) : route('kanban.columns.store', $board) }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card card-body form-grid">
            <x-form.input name="name" class="span-full" :label="__('kanban.columns.name')" :value="old('name', $column->name)" required maxlength="60" />
            <x-form.select name="tone" :label="__('kanban.columns.tone')" :options="App\Enums\KanbanTone::options()" :value="old('tone', $column->tone->value)" required />
            <x-form.input name="card_limit" type="number" min="1" max="999" inputmode="numeric" :label="__('kanban.columns.limit')" :value="old('card_limit', $column->card_limit)" :hint="__('kanban.columns.limit_hint')" />
            <label class="span-full inline-flex min-h-touch items-center gap-2 text-sm">
                <input type="hidden" name="is_done" value="0">
                <input type="checkbox" name="is_done" value="1" class="checkbox" @checked((bool) old('is_done', $column->is_done))>
                {{ __('kanban.columns.is_done') }}
            </label>
        </section>

        <x-form-actions>
            <a href="{{ route('kanban.columns.index', $board) }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ __('app.actions.save') }}</button>
        </x-form-actions>
    </form>
</x-layouts.app>

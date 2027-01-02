@php
    $canSave = auth()->user()->can('updateContent', $board);
    $timezone = auth()->user()->company->timezone();
    $date = fn ($value) => $value->setTimezone($timezone)->format(__('app.formats.datetime'));
@endphp
<x-layouts.app :title="$card->title">
    <x-page-header help="kanban_card" :title="$card->title" :breadcrumbs="[['label' => __('kanban.title'), 'url' => route('kanban.index')], ['label' => $board->name, 'url' => route('kanban.show', $board)], ['label' => $card->title]]" />

    <p class="flex flex-wrap items-center gap-2 text-sm text-ink-muted">
        @if ($card->done_at)
            <span class="badge badge-success">{{ __('kanban.cards.done', ['date' => $date($card->done_at)]) }}</span>
        @elseif ($card->isOverdue($today))
            <span class="badge badge-danger">{{ __('kanban.cards.overdue', ['date' => $card->due_date->format('d/m/Y')]) }}</span>
        @endif
        {{ $card->creator ? __('kanban.cards.created_by', ['name' => $card->creator->name, 'date' => $date($card->created_at)]) : __('kanban.cards.created', ['date' => $date($card->created_at)]) }}
    </p>

    @if (! $canSave)
        <p class="alert alert-warn" role="status">{{ __('app.common.read_only') }}</p>
    @endif

    <form method="POST" action="{{ route('kanban.cards.update', [$board, $card]) }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @method('PUT')
        <section class="card card-body form-grid">
            <x-form.input name="title" class="span-full" :label="__('kanban.cards.title')" :value="old('title', $card->title)" required maxlength="200" :disabled="! $canSave" />
            <x-form.textarea name="description" class="span-full" :label="__('kanban.cards.description')" :value="old('description', $card->description)" maxlength="5000" :disabled="! $canSave" />
            <x-form.select name="column" :label="__('kanban.cards.column')" :options="$columns->pluck('name', 'uuid')->all()" :value="old('column', $card->column->uuid)" required :disabled="! $canSave" />
            <x-form.select name="priority" :label="__('kanban.cards.priority')" :options="App\Enums\KanbanPriority::options()" :value="old('priority', $card->priority->value)" required :disabled="! $canSave" />
            <x-form.select name="tender" class="span-full" :label="__('kanban.cards.tender')" :options="['' => __('kanban.cards.no_tender')] + $tenderOptions" :value="old('tender', $card->tender?->uuid)" :disabled="! $canSave" :hint="__('kanban.cards.tender_hint')" />
            <x-form.select name="public_body" class="span-full" :label="__('kanban.cards.public_body')" :options="['' => __('kanban.cards.no_link')] + $bodyOptions" :value="old('public_body', $card->publicBody?->uuid)" :disabled="! $canSave" />
            <x-form.select name="product" :label="__('kanban.cards.product')" :options="['' => __('kanban.cards.no_link')] + $productOptions" :value="old('product', $card->product?->uuid)" :disabled="! $canSave" />
            <x-form.select name="supplier" :label="__('kanban.cards.supplier')" :options="['' => __('kanban.cards.no_link')] + $supplierOptions" :value="old('supplier', $card->supplier?->uuid)" :disabled="! $canSave" />
            <x-form.select name="color" :label="__('kanban.cards.color')" :options="['' => __('kanban.cards.no_color')] + App\Enums\KanbanCardColor::options()" :value="old('color', $card->color?->value)" :disabled="! $canSave" />
            <x-form.input name="due_date" type="date" :label="__('kanban.cards.due_date')" :value="old('due_date', $card->due_date?->toDateString())" :disabled="! $canSave" />
            <fieldset class="span-full min-w-0">
                <legend class="field-label">{{ __('kanban.cards.assignees') }}</legend>
                @include('kanban._people', ['name' => 'assignees[]', 'people' => $people, 'selected' => old('assignees', $card->assignees->pluck('uuid')->all()), 'disabled' => ! $canSave])
                <x-input-error name="assignees.*" />
            </fieldset>
        </section>

        <x-form-actions>
            <a href="{{ route('kanban.show', $board) }}" class="btn btn-secondary">{{ $canSave ? __('app.actions.cancel') : __('app.actions.back') }}</a>
            @if ($canSave)
                <button type="submit" class="btn btn-primary">{{ __('app.actions.save') }}</button>
            @endif
        </x-form-actions>
    </form>

    @include('kanban._subtasks')

    <section class="card card-body flex flex-col gap-3">
        @if ($card->tender && auth()->user()->can('view', $card->tender))
            <p class="text-sm"><span class="field-label">{{ __('kanban.cards.tender') }}</span><br><a href="{{ route('tenders.show', $card->tender) }}" class="link">{{ $card->tender->number }} · {{ $card->tender->object }}</a></p>
        @endif
        @if ($card->publicBody && auth()->user()->can('view', $card->publicBody))
            <p class="text-sm"><span class="field-label">{{ __('kanban.cards.public_body') }}</span><br><a href="{{ route('public-bodies.edit', $card->publicBody) }}" class="link">{{ $card->publicBody->name }}</a></p>
        @endif
        @if ($card->product && auth()->user()->can('view', $card->product))
            <p class="text-sm"><span class="field-label">{{ __('kanban.cards.product') }}</span><br><a href="{{ route('products.edit', $card->product) }}" class="link">{{ $card->product->name }}</a></p>
        @endif
        @if ($card->supplier && auth()->user()->can('view', $card->supplier))
            <p class="text-sm"><span class="field-label">{{ __('kanban.cards.supplier') }}</span><br><a href="{{ route('suppliers.show', $card->supplier) }}" class="link">{{ $card->supplier->name }}</a></p>
        @endif
        <p class="text-sm text-ink-muted"><span class="field-label">{{ __('kanban.cards.link') }}</span><br><a href="{{ route('kanban.cards.show', [$board, $card]) }}" class="break-all text-brand-700 underline">{{ route('kanban.cards.show', [$board, $card]) }}</a></p>
        @if ($card->archived_at)
            <p class="alert alert-warn" role="status">{{ __('kanban.cards.archived') }} · {{ __('kanban.cards.archive_hint') }}</p>
        @endif
        @can('updateContent', $board)
            <div class="flex flex-wrap gap-2">
                @if ($card->archived_at)
                    <form method="POST" action="{{ route('kanban.cards.restore', [$board, $card]) }}">@csrf<button type="submit" class="btn btn-secondary">{{ __('kanban.cards.restore') }}</button></form>
                @else
                    <form method="POST" action="{{ route('kanban.cards.archive', [$board, $card]) }}">@csrf<button type="submit" class="btn btn-secondary">{{ __('kanban.cards.archive') }}</button></form>
                @endif
            </div>
        @endcan
        @can('addCards', $board)
            <form method="POST" action="{{ route('kanban.cards.duplicate', [$board, $card]) }}">@csrf<button type="submit" class="btn btn-secondary">{{ __('kanban.cards.duplicate') }}</button></form>
        @endcan
    </section>

    @can('delete', $board)
        <x-confirm-form :action="route('kanban.cards.destroy', [$board, $card])" method="DELETE" :confirm="__('kanban.cards.delete_confirm', ['title' => $card->title])">
            <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('kanban.cards.delete') }}</button>
        </x-confirm-form>
    @endcan
</x-layouts.app>

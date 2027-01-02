<x-layouts.app :title="__('kanban.activity.title')">
    <x-page-header :title="__('kanban.activity.title')" :subtitle="__('kanban.activity.subtitle', ['board' => $board->name])" :breadcrumbs="[['label' => __('kanban.title'), 'url' => route('kanban.index')], ['label' => $board->name, 'url' => route('kanban.show', $board)], ['label' => __('kanban.activity.title')]]" />

    <section class="card">
        <ol>
            @foreach ($activities as $activity)
                <li class="flex flex-col gap-0.5 border-b border-line-soft px-4 py-3 text-sm last:border-b-0 sm:px-5">
                    <span class="break-words"><strong class="font-semibold">{{ $activity->user?->name ?? __('kanban.activity.system') }}</strong> {{ $activity->describe() }}</span>
                    <time class="text-xs text-ink-muted" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->setTimezone($timezone)->format(__('app.formats.datetime')) }}</time>
                </li>
            @endforeach
        </ol>
        <x-list-footer :paginator="$activities" :label="trans_choice('kanban.activity.count', $activities->total(), ['count' => $activities->total()])" />
    </section>
</x-layouts.app>

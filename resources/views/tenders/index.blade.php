@php
    use App\Enums\Module;
    use App\Enums\TenderItemResult;
    use App\Enums\TenderStatus;
    use App\Models\Tender;
    $user = auth()->user();
    $tab = $filters['tab'] ?? 'all';
    $period = $filters['period'] ?? 'recent';
    $mode = $board ? 'board' : 'list';
    $tabUrl = fn (string $key) => route('tenders.index', array_filter(array_merge($filters, ['tab' => $key === 'all' ? null : $key, 'view' => $mode]), fn ($v) => $v !== null));
    $viewUrl = fn (string $view) => route('tenders.index', array_filter(array_merge($filters, ['view' => $view]), fn ($v) => $v !== null));
    $listUrl = fn (string $key) => route('tenders.index', array_filter(array_merge($filters, ['tab' => $key]), fn ($v) => $v !== null));
    $boardTotal = collect($columns)->sum('total');
    $isEmpty = $board ? $boardTotal === 0 : $tenders->isEmpty();
@endphp
<x-layouts.app :title="__('tenders.title')">
    <x-page-header help="tenders" :title="__('tenders.title')">
        @if ($user->can('tenders.export') || $user->can('tenders.create'))
            <x-slot:actions>
                @canModule(Module::Tenders, 'export')
                    <a href="{{ route('tenders.export', $filters) }}" class="btn btn-secondary">{{ __('app.actions.export') }}</a>
                @endcanModule
                @canModule(Module::Tenders, 'create')
                    <a href="{{ route('tenders.create') }}" class="btn btn-primary">{{ __('tenders.new') }}</a>
                @endcanModule
            </x-slot:actions>
        @endif
    </x-page-header>

    <nav class="seg" aria-label="{{ __('tenders.views.label') }}">
        <a href="{{ $viewUrl('list') }}" @if (! $board) aria-current="page" @endif>{{ __('tenders.views.list') }}</a>
        <a href="{{ $viewUrl('board') }}" @if ($board) aria-current="page" @endif>{{ __('tenders.views.board') }}</a>
    </nav>


    @if ($counts['pending'] > 0)
        <div class="alert alert-warn flex-wrap items-center justify-between" role="status">
            <div>
                <p class="font-semibold">{{ trans_choice('tenders.queue.banner', $counts['pending'], ['count' => $counts['pending']]) }}</p>
                <p>{{ __('tenders.queue.banner_text') }}</p>
            </div>
            @if ($tab !== 'pending')
                <a href="{{ $tabUrl('pending') }}" class="btn btn-secondary">{{ __('tenders.queue.see') }}</a>
            @endif
        </div>
    @endif

    <section class="card">
        <form method="GET" action="{{ route('tenders.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <input type="hidden" name="view" value="{{ $mode }}">
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ $canSeePublicBodies ? __('tenders.search_placeholder') : __('tenders.search_placeholder_no_public_body') }}">
            </div>
            <div class="filter-field">
                <label for="tab" class="field-label">{{ __('tenders.filters.result') }}</label>
                <select x-picker id="tab" name="tab" class="input">
                    @foreach (Tender::TABS as $key)
                        <option value="{{ $key === 'all' ? '' : $key }}" @selected($tab === $key)>{{ $key === 'all' ? __('tenders.tabs.all') : __('tenders.tabs.'.$key) }} ({{ $counts[$key] }})</option>
                    @endforeach
                </select>
            </div>
            @if ($canSeePublicBodies)
                <div class="filter-field">
                    <label for="public_body" class="field-label">{{ __('tenders.filters.public_body') }}</label>
                    <select x-picker id="public_body" name="public_body" class="input">
                        <option value="">{{ __('tenders.filters.all_public_bodies') }}</option>
                        @foreach ($publicBodies as $body)
                            <option value="{{ $body->uuid }}" @selected(($filters['public_body'] ?? null) === $body->uuid)>{{ $body->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="filter-field">
                <label for="period" class="field-label">{{ __('tenders.filters.session') }}</label>
                <select x-picker id="period" name="period" class="input">
                    @foreach (Tender::PERIODS as $key)
                        <option value="{{ $key === 'recent' ? '' : $key }}" @selected($period === $key)>{{ __('tenders.periods.'.$key) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field sm:w-40">
                <label for="from" class="field-label">{{ __('tenders.filters.from') }}</label>
                <input id="from" name="from" type="date" data-filter-group="date" value="{{ $filters['from'] ?? '' }}" min="2000-01-01" max="2099-12-31" class="input" @error('from') aria-invalid="true" @enderror>
                <x-input-error name="from" />
            </div>
            <div class="filter-field sm:w-40">
                <label for="to" class="field-label">{{ __('tenders.filters.to') }}</label>
                <input id="to" name="to" type="date" data-filter-group="date" value="{{ $filters['to'] ?? '' }}" min="2000-01-01" max="2099-12-31" class="input" @error('to') aria-invalid="true" @enderror>
                <x-input-error name="to" />
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ route('tenders.index', ['view' => $mode]) }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        @if ($isEmpty)
            @if ($filters !== [])
                <x-empty-state :title="__('tenders.empty_search')" icon="tenders" />
            @else
                <x-empty-state :title="__('tenders.empty_title')" :text="__('tenders.empty_text')" icon="tenders">
                    @canModule(Module::Tenders, 'create')
                        <a href="{{ route('tenders.create') }}" class="btn btn-primary mt-2">{{ __('tenders.new') }}</a>
                    @endcanModule
                </x-empty-state>
            @endif
        @elseif ($board)
            <div class="grid grid-cols-1 gap-4 p-4 sm:p-5 md:grid-cols-2 xl:grid-cols-4" aria-label="{{ __('tenders.views.board') }}">
                @foreach ($columns as $column)
                    <section class="flex min-w-0 flex-col gap-3 rounded-lg border border-line bg-surface-alt p-3" aria-labelledby="board-{{ $column['key'] }}">
                        <header class="flex items-center justify-between gap-2">
                            <h2 id="board-{{ $column['key'] }}" class="text-sm font-semibold">{{ __('tenders.tabs.'.$column['key']) }}</h2>
                            <span class="pill-count tabular-nums">{{ $column['total'] }}</span>
                        </header>

                        @forelse ($column['tenders'] as $tender)
                            <article class="flex min-w-0 flex-col gap-2 rounded-md border border-line bg-surface p-3">
                                <a href="{{ route('tenders.show', $tender) }}" class="link link-touch whitespace-nowrap">{{ $tender->number }}</a>
                                @if ($canSeePublicBodies)
                                    <span class="text-sm font-medium">{{ $tender->publicBody->name }}</span>
                                @endif
                                <span class="text-xs tabular-nums text-ink-muted">{{ $tender->localSessionAt($company)->format(__('app.formats.datetime')) }}</span>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <x-tenders.status-badge :tender="$tender" />
                                    <span class="text-xs tabular-nums text-ink-muted">{{ __('tenders.board.items_informed', ['informed' => $tender->informed_items_count, 'total' => $tender->items_count]) }}</span>
                                </div>
                            </article>
                        @empty
                            <p class="text-sm text-ink-muted">{{ __('tenders.board.empty_column') }}</p>
                        @endforelse

                        @if ($column['total'] > $column['tenders']->count())
                            <a href="{{ $listUrl($column['key']) }}" class="link link-touch text-sm">{{ __('tenders.board.see_all', ['count' => $column['total']]) }}</a>
                        @endif
                    </section>
                @endforeach
            </div>
            <div class="border-t border-line px-4 py-3 sm:px-5">
                <p class="text-sm text-ink-muted">{{ __('tenders.board.footer', ['total' => $boardTotal, 'limit' => $boardLimit]) }}</p>
            </div>
        @else
            <div class="flex justify-end px-4 pt-3 max-lg:hidden sm:px-5" x-data="densityToggle">
                <button type="button" class="btn btn-secondary" x-on:click="toggle" x-bind:aria-pressed="compact" aria-pressed="false">{{ __('app.ux.density_compact') }}</button>
            </div>
            <table class="rtable rtable-wide" data-list x-data="sortableTable">
                <thead>
                    <tr>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('tenders.columns.number') }}</button></th>
                        @if ($canSeePublicBodies)
                            <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('tenders.columns.public_body') }}</button></th>
                        @endif
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('tenders.columns.session') }}</button></th>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('tenders.columns.items') }}</button></th>
                        <th scope="col">{{ __('tenders.columns.result') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tenders as $tender)
                        @php
                            $local = $tender->localSessionAt($company);
                            $countdown = $tender->sessionCountdown();
                            $missing = $tender->items_count - $tender->informed_items_count;
                            $summary = collect(TenderItemResult::informed())
                                ->filter(fn ($r) => $tender->{$r->value.'_items_count'} > 0)
                                ->map(fn ($r) => trans_choice('tenders.result_summary.'.$r->value, $tender->{$r->value.'_items_count'}, ['count' => $tender->{$r->value.'_items_count'}]))
                                ->implode(' · ');
                        @endphp
                        <tr @class(['row-pending' => $tender->status === TenderStatus::Pending])>
                            <td data-label="{{ __('tenders.columns.number') }}">
                                <span class="flex min-w-0 flex-col items-start">
                                    <a href="{{ route('tenders.show', $tender) }}" class="link link-touch whitespace-nowrap">{{ $tender->number }}</a>
                                    <span class="text-xs tabular-nums text-ink-muted">{{ __('tenders.show.uasg') }} {{ $tender->uasg }}</span>
                                </span>
                            </td>
                            @if ($canSeePublicBodies)
                                <td data-label="{{ __('tenders.columns.public_body') }}">
                                    <span class="font-medium">{{ $tender->publicBody->name }}</span>
                                </td>
                            @endif
                            <td data-label="{{ __('tenders.columns.session') }}" data-sort-value="{{ $local->format('Y-m-d H:i') }}" class="whitespace-nowrap tabular-nums">
                                <span class="flex flex-col items-start">
                                    <span>{{ $local->format(__('app.formats.datetime')) }}</span>
                                    <span class="text-xs text-ink-muted">{{ trans_choice('tenders.summary.countdown.'.($countdown['passed'] ? 'ended' : 'ending').'.'.$countdown['unit'], $countdown['amount'], ['count' => $countdown['amount']]) }}</span>
                                </span>
                            </td>
                            <td data-label="{{ __('tenders.columns.items') }}" data-sort-value="{{ $tender->items_count }}" class="tabular-nums">{{ $tender->items_count }}</td>
                            <td data-label="{{ __('tenders.columns.result') }}">
                                <span class="flex min-w-0 flex-col items-start gap-1">
                                    @if ($tender->status === TenderStatus::Won || $tender->status === TenderStatus::PartiallyWon)
                                        <span class="badge badge-success whitespace-nowrap">{{ __('tenders.summary.won_of', ['won' => $tender->won_items_count, 'total' => $tender->items_count]) }}</span>
                                    @else
                                        <x-tenders.status-badge :tender="$tender" />
                                    @endif
                                    <span class="text-xs text-ink-muted">
                                        @if ($tender->status === TenderStatus::Pending)
                                            {{ $tender->items_count === 0 ? __('tenders.summary.no_items') : trans_choice('tenders.summary.without_result', $missing, ['count' => $missing]) }}
                                        @elseif ($tender->status === TenderStatus::Scheduled)
                                            {{ __('tenders.summary.session_on', ['date' => $local->format('d/m')]) }}
                                        @else
                                            {{ $summary }}
                                        @endif
                                    </span>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @unless ($board)
            <x-list-footer :paginator="$tenders" :label="__('tenders.showing', ['shown' => $tenders->total(), 'total' => $counts['all']])" />
        @endunless
    </section>
</x-layouts.app>

@php use App\Enums\Module; @endphp
<x-layouts.app :title="__('public_bodies.title')">
    <x-page-header help="public_bodies" :title="__('public_bodies.title')">
        @if (auth()->user()->can('public_bodies.export') || auth()->user()->can('public_bodies.create'))
            <x-slot:actions>
                @canModule(Module::PublicBodies, 'export')
                    <a href="{{ route('public-bodies.export', $filters) }}" class="btn btn-secondary">{{ __('app.actions.export') }}</a>
                @endcanModule
                @canModule(Module::PublicBodies, 'create')
                    <a href="{{ route('public-bodies.create') }}" class="btn btn-primary">{{ __('public_bodies.new') }}</a>
                @endcanModule
            </x-slot:actions>
        @endif
    </x-page-header>

    <section class="card">
        <form method="GET" action="{{ route('public-bodies.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __('public_bodies.search_placeholder') }}">
            </div>
            <div>
                <label for="sphere" class="field-label">{{ __('public_bodies.filters.sphere') }}</label>
                <select x-picker id="sphere" name="sphere" class="input">
                    <option value="">{{ __('public_bodies.filters.all_spheres') }}</option>
                    @foreach (\App\Models\PublicBody::SPHERES as $sphere)
                        <option value="{{ $sphere }}" @selected(($filters['sphere'] ?? null) === $sphere)>{{ __('public_bodies.options.sphere.'.$sphere) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="state" class="field-label">{{ __('public_bodies.filters.state') }}</label>
                <select x-picker id="state" name="state" class="input">
                    <option value="">{{ __('public_bodies.filters.all_states') }}</option>
                    @foreach (\App\Models\PublicBody::STATES as $state)
                        <option value="{{ $state }}" @selected(($filters['state'] ?? null) === $state)>{{ $state }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ route('public-bodies.index') }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        @if ($publicBodies->isEmpty())
            @if ($filters !== [])
                <x-empty-state :title="__('public_bodies.empty_search')" />
            @else
                <x-empty-state :title="__('public_bodies.empty_title')" :text="__('public_bodies.empty_text')" icon="public_bodies">
                    @canModule(Module::PublicBodies, 'create')
                        <a href="{{ route('public-bodies.create') }}" class="btn btn-primary mt-2">{{ __('public_bodies.new') }}</a>
                    @endcanModule
                </x-empty-state>
            @endif
        @else
            <table class="rtable" x-data="sortableTable">
                <thead>
                    <tr>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('public_bodies.fields.name') }}</button></th>
                        @if ($canSeeTenders)
                            <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('tenders.public_bodies.tenders') }}</button></th>
                            <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('tenders.public_bodies.last_tender') }}</button></th>
                        @endif
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($publicBodies as $body)
                        <tr>
                            <td data-label="{{ __('public_bodies.fields.name') }}" data-sort-value="{{ $body->name }}" class="cell-main"><strong class="font-semibold">{{ $body->name }}</strong></td>
                            @if ($canSeeTenders)
                                <td data-label="{{ __('tenders.public_bodies.tenders') }}" class="tabular-nums">{{ $body->tenders_count }}</td>
                                <td data-label="{{ __('tenders.public_bodies.last_tender') }}" data-sort-value="{{ $body->tenders_max_session_at ?? '' }}" class="whitespace-nowrap tabular-nums">{{ $body->tenders_max_session_at ? \Carbon\CarbonImmutable::parse($body->tenders_max_session_at, 'UTC')->setTimezone($timezone)->format(__('app.formats.date')) : __('app.common.none') }}</td>
                            @endif
                            <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                <x-row-actions
                                    :edit-url="route('public-bodies.edit', $body)"
                                    :edit-label="auth()->user()->can('public_bodies.update') ? __('app.actions.edit') : __('app.actions.view')"
                                    :delete-url="auth()->user()->can('public_bodies.delete') ? route('public-bodies.destroy', $body) : null"
                                    :confirm="__('public_bodies.confirm_delete', ['name' => $body->name])"
                                    :name="$body->name" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <x-list-footer :paginator="$publicBodies" :label="trans_choice('public_bodies.count', $publicBodies->total(), ['count' => $publicBodies->total()])" />
    </section>
</x-layouts.app>

@php use App\Enums\Module; @endphp
<x-layouts.app :title="__('public_bodies.title')">
    <x-page-header :title="__('public_bodies.title')">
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
        <form method="GET" action="{{ route('public-bodies.index') }}" class="filter-bar" role="search">
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __('public_bodies.search_placeholder') }}">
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
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('public_bodies.fields.name') }}</th>
                        <th scope="col">{{ __('public_bodies.fields.buying_unit') }}</th>
                        <th scope="col">{{ __('public_bodies.fields.uasg') }}</th>
                        @if ($canSeeTenders)
                            <th scope="col">{{ __('tenders.public_bodies.tenders') }}</th>
                            <th scope="col">{{ __('tenders.public_bodies.last_tender') }}</th>
                        @endif
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($publicBodies as $body)
                        <tr>
                            <td data-label="{{ __('public_bodies.fields.name') }}" class="cell-main"><strong class="font-semibold">{{ $body->name }}</strong></td>
                            <td data-label="{{ __('public_bodies.fields.buying_unit') }}">{{ $body->buying_unit }}</td>
                            <td data-label="{{ __('public_bodies.fields.uasg') }}" class="whitespace-nowrap tabular-nums">{{ $body->uasg }}</td>
                            @if ($canSeeTenders)
                                <td data-label="{{ __('tenders.public_bodies.tenders') }}" class="tabular-nums">{{ $body->tenders_count }}</td>
                                <td data-label="{{ __('tenders.public_bodies.last_tender') }}" class="whitespace-nowrap tabular-nums">{{ $body->tenders_max_session_at ? \Carbon\CarbonImmutable::parse($body->tenders_max_session_at, 'UTC')->setTimezone($timezone)->format(__('app.formats.date')) : __('app.common.none') }}</td>
                            @endif
                            <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                <x-row-actions
                                    :edit-url="route('public-bodies.edit', $body)"
                                    :edit-label="auth()->user()->can('public_bodies.update') ? __('app.actions.edit') : __('app.actions.view')"
                                    :delete-url="auth()->user()->can('public_bodies.delete') ? route('public-bodies.destroy', $body) : null"
                                    :confirm="__('public_bodies.confirm_delete', ['name' => $body->name.' ('.$body->uasg.')'])"
                                    :name="$body->name.' '.$body->uasg" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <x-list-footer :paginator="$publicBodies" :label="trans_choice('public_bodies.count', $publicBodies->total(), ['count' => $publicBodies->total()])" />
    </section>
</x-layouts.app>

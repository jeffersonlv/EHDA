@php
    use App\Enums\Module;
    $user = auth()->user();
    $segmentQuery = fn ($segment) => array_filter(['segment' => $segment?->uuid, 'type' => $filters['type'] ?? null]);
@endphp
<x-layouts.app :title="__('products.title')">
    <x-page-header help="products" :title="__('products.title')">
        @if ($user->can('products.export') || $user->can('products.create'))
            <x-slot:actions>
                @canModule(Module::Products, 'export')
                    <a href="{{ route('products.export', $filters) }}" class="btn btn-secondary">{{ __('app.actions.export') }}</a>
                @endcanModule
                @canModule(Module::Products, 'create')
                    <a href="{{ route('segments.create') }}" class="btn btn-secondary">{{ __('products.segments.new') }}</a>
                    @if ($segments->isNotEmpty())
                        <a href="{{ route('products.create', $currentSegment ? ['segment' => $currentSegment->uuid] : []) }}" class="btn btn-primary">{{ __('products.new') }}</a>
                    @endif
                @endcanModule
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-[16.5rem_minmax(0,1fr)]">
        {{-- Segmentos: coluna lateral no desktop, pílulas abaixo de 1024 px (Resp14). --}}
        <nav class="card lg:self-start" aria-label="{{ __('products.segments.title') }}">
            <div class="card-header max-lg:hidden">
                <h2 class="section-title">{{ __('products.segments.title') }}</h2>
            </div>
            <ul class="flex flex-wrap gap-2 p-3 lg:flex-col lg:flex-nowrap lg:gap-0.5">
                <li class="lg:flex">
                    <a href="{{ route('products.index', $segmentQuery(null)) }}" @if (! $currentSegment && empty($filters['segment'])) aria-current="page" @endif class="pill lg:side-item lg:rounded-md lg:border-0">
                        <span>{{ __('products.segments.all') }}</span>
                        <span class="pill-count tabular-nums">{{ $totalProducts }}</span>
                    </a>
                </li>
                @foreach ($segments as $segment)
                    <li class="flex items-center gap-1">
                        <a href="{{ route('products.index', $segmentQuery($segment)) }}" @if ($currentSegment?->is($segment)) aria-current="page" @endif class="pill lg:side-item lg:rounded-md lg:border-0">
                            <span class="min-w-0 break-words">{{ $segment->name }}</span>
                            <span class="pill-count tabular-nums">{{ $segment->products_count }}</span>
                        </a>
                    </li>
                @endforeach
                @if ($segments->isEmpty())
                    <li class="px-3 py-2 text-sm text-ink-muted">{{ __('products.segments.empty') }}</li>
                @endif
            </ul>
            @if ($currentSegment && ($user->can('products.update') || $user->can('products.delete')))
                <div class="flex flex-wrap gap-2 border-t border-line p-3">
                    @canModule(Module::Products, 'update')
                        <a href="{{ route('segments.edit', $currentSegment) }}" class="btn btn-secondary flex-1">{{ __('app.actions.edit') }}<span class="sr-only"> {{ $currentSegment->name }}</span></a>
                    @endcanModule
                    @canModule(Module::Products, 'delete')
                        <x-confirm-form :action="route('segments.destroy', $currentSegment)" method="DELETE" :confirm="__('products.segments.confirm_delete', ['name' => $currentSegment->name])" class="flex flex-1">
                            <button type="submit" class="btn btn-secondary flex-1 text-danger-fg">{{ __('app.actions.delete') }}<span class="sr-only"> {{ $currentSegment->name }}</span></button>
                        </x-confirm-form>
                    @endcanModule
                </div>
            @endif
        </nav>

        <section class="card">
            <div class="card-header">
                <h2 class="section-title">{{ $currentSegment?->name ?? __('products.segments.all') }}</h2>
            </div>

            <form method="GET" action="{{ route('products.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
                @if (! empty($filters['segment']))
                    <input type="hidden" name="segment" value="{{ $filters['segment'] }}">
                @endif
                <div class="filter-grow">
                    <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                    <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __('products.search_placeholder') }}">
                </div>
                <div class="filter-field">
                    <label for="type" class="field-label">{{ __('products.fields.type') }}</label>
                    <select x-picker id="type" name="type" class="input">
                        <option value="">{{ __('products.all_types') }}</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(($filters['type'] ?? null) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            </form>

            @if ($products->isEmpty())
                @if (! empty($filters['q']) || ! empty($filters['type']))
                    <x-empty-state :title="__('products.empty_search')" />
                @elseif ($segments->isEmpty())
                    <x-empty-state :title="__('products.empty_title')" :text="__('products.no_segments')" icon="products">
                        @canModule(Module::Products, 'create')
                            <a href="{{ route('segments.create') }}" class="btn btn-primary mt-2">{{ __('products.segments.new') }}</a>
                        @endcanModule
                    </x-empty-state>
                @else
                    <x-empty-state :title="__('products.empty_title')" :text="__('products.empty_text')" icon="products">
                        @canModule(Module::Products, 'create')
                            <a href="{{ route('products.create', $currentSegment ? ['segment' => $currentSegment->uuid] : []) }}" class="btn btn-primary mt-2">{{ __('products.new') }}</a>
                        @endcanModule
                    </x-empty-state>
                @endif
            @else
                <table class="rtable" x-data="sortableTable">
                    <thead>
                        <tr>
                            <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('products.fields.name') }}</button></th>
                            <th scope="col">{{ __('products.fields.type') }}</th>
                            <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('products.fields.unit') }}</button></th>
                            @if ($canSeeSuppliers)
                                <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('products.fields.suppliers_count') }}</button></th>
                                <th scope="col">{{ __('products.fields.suppliers') }}</th>
                            @endif
                            <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            <tr>
                                <td data-label="{{ __('products.fields.name') }}" data-sort-value="{{ $product->name }}" class="cell-main">
                                    <a href="{{ route('products.edit', $product) }}" class="link link-touch">{{ $product->name }}</a>
                                    @if (! $currentSegment)
                                        <span class="block text-xs text-ink-muted">{{ $product->segment->name }}</span>
                                    @endif
                                </td>
                                <td data-label="{{ __('products.fields.type') }}">
                                    <span @class(['badge justify-self-start', 'badge-neutral' => $product->type === \App\Enums\ProductType::Product, 'badge-brand' => $product->type === \App\Enums\ProductType::Service])>{{ $product->type->label() }}</span>
                                </td>
                                <td data-label="{{ __('products.fields.unit') }}" data-sort-value="{{ $product->unit ?? '' }}">{{ $product->unit ?? __('app.common.none') }}</td>
                                @if ($canSeeSuppliers)
                                    <td data-label="{{ __('products.fields.suppliers_count') }}" class="tabular-nums">{{ $product->suppliers_count }}</td>
                                    @php $names = $product->suppliers->pluck('name'); @endphp
                                    <td data-label="{{ __('products.fields.suppliers') }}" class="cell-wide text-ink-soft">
                                        @if ($names->isEmpty())
                                            <span class="text-ink-muted">{{ __('products.no_suppliers') }}</span>
                                        @elseif ($names->count() <= 2)
                                            {{ $names->implode(', ') }}
                                        @else
                                            {{-- QA1-03: celular/tablet mostram todos os nomes; desktop mostra 2 + "+N" (os demais para leitor de tela e no title). --}}
                                            <span class="lg:hidden">{{ $names->implode(', ') }}</span>
                                            <span class="max-lg:hidden" title="{{ $names->slice(2)->implode(', ') }}">{{ $names->take(2)->implode(', ') }}, <span class="badge badge-neutral" aria-hidden="true">{{ __('products.more_suppliers', ['count' => $names->count() - 2]) }}</span><span class="sr-only">{{ $names->slice(2)->implode(', ') }}</span></span>
                                        @endif
                                    </td>
                                @endif
                                <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                    <x-row-actions
                                        :edit-url="route('products.edit', $product)"
                                        :edit-label="$user->can('products.update') ? __('app.actions.edit') : __('app.actions.view')"
                                        :delete-url="$user->can('products.delete') ? route('products.destroy', $product) : null"
                                        :confirm="__('products.confirm_delete', ['name' => $product->name])"
                                        :name="$product->name" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <x-list-footer :paginator="$products" :label="$currentSegment
                ? trans_choice('products.count_in', $products->total(), ['count' => $products->total(), 'segment' => $currentSegment->name])
                : trans_choice('products.count', $products->total(), ['count' => $products->total()])" />
        </section>
    </div>
</x-layouts.app>

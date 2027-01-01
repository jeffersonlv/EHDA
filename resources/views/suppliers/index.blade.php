@php
    use App\Enums\Module;
    $user = auth()->user();
@endphp
<x-layouts.app :title="__('suppliers.title')">
    <x-page-header help="suppliers" :title="__('suppliers.title')">
        @if ($user->can('suppliers.export') || $user->can('suppliers.create'))
            <x-slot:actions>
                @canModule(Module::Suppliers, 'export')
                    <a href="{{ route('suppliers.export', $filters) }}" class="btn btn-secondary">{{ __('app.actions.export') }}</a>
                @endcanModule
                @canModule(Module::Suppliers, 'create')
                    <a href="{{ route('suppliers.create') }}" class="btn btn-primary">{{ __('suppliers.new') }}</a>
                @endcanModule
            </x-slot:actions>
        @endif
    </x-page-header>

    <section class="card">
        <form method="GET" action="{{ route('suppliers.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __('suppliers.search_placeholder') }}">
            </div>
            @if ($canSeeProducts)
                <div class="filter-field">
                    <label for="segment" class="field-label">{{ __('suppliers.fields.segment') }}</label>
                    <select x-picker id="segment" name="segment" class="input">
                        <option value="">{{ __('suppliers.all_segments') }}</option>
                        @foreach ($segments as $segment)
                            <option value="{{ $segment->uuid }}" @selected(($filters['segment'] ?? null) === $segment->uuid)>{{ $segment->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filter-field">
                    <label for="product" class="field-label">{{ __('suppliers.fields.product') }}</label>
                    <select x-picker id="product" name="product" class="input">
                        <option value="">{{ __('suppliers.any_product') }}</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->uuid }}" @selected(($filters['product'] ?? null) === $product->uuid)>{{ $product->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ route('suppliers.index') }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        @if ($suppliers->isEmpty())
            @if ($filters !== [])
                <x-empty-state :title="__('suppliers.empty_search')" />
            @else
                <x-empty-state :title="__('suppliers.empty_title')" :text="__('suppliers.empty_text')" icon="suppliers">
                    @canModule(Module::Suppliers, 'create')
                        <a href="{{ route('suppliers.create') }}" class="btn btn-primary mt-2">{{ __('suppliers.new') }}</a>
                    @endcanModule
                </x-empty-state>
            @endif
        @else
            <div class="flex justify-end px-4 pt-3 max-lg:hidden sm:px-5" x-data="densityToggle">
                <button type="button" class="btn btn-secondary" x-on:click="toggle" x-bind:aria-pressed="compact" aria-pressed="false">{{ __('app.ux.density_compact') }}</button>
            </div>
            <table class="rtable rtable-wide" x-data="sortableTable">
                <thead>
                    <tr>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('suppliers.fields.supplier') }}</button></th>
                        <th scope="col" class="cell-sortable"><button type="button" class="sort-btn" x-on:click="sort($el.closest('th'))">{{ __('suppliers.fields.cnpj') }}</button></th>
                        <th scope="col">{{ __('suppliers.fields.segments') }}</th>
                        <th scope="col">{{ __('suppliers.fields.primary_contact') }}</th>
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($suppliers as $supplier)
                        @php $contact = $supplier->primaryContact; @endphp
                        <tr>
                            <td data-label="{{ __('suppliers.fields.supplier') }}" data-sort-value="{{ $supplier->name }}" class="cell-main">
                                <span class="flex min-w-0 flex-col">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('suppliers.show', $supplier) }}" class="link link-touch">{{ $supplier->name }}</a>
                                        @unless ($supplier->active)
                                            <span class="badge badge-neutral">{{ __('suppliers.status.inactive') }}</span>
                                        @endunless
                                        @if ($supplier->catalog_items_count > 0)
                                            <span class="inline-flex items-center gap-1 text-xs text-ink-muted" title="{{ trans_choice('suppliers.catalog.items_count', $supplier->catalog_items_count, ['count' => $supplier->catalog_items_count]) }}">
                                                <x-icon name="attachment" :size="14" />
                                                <span class="sr-only">{{ trans_choice('suppliers.catalog.items_count', $supplier->catalog_items_count, ['count' => $supplier->catalog_items_count]) }}</span>
                                            </span>
                                        @endif
                                    </span>
                                    <span class="text-xs text-ink-muted">{{ $supplier->legal_name }}</span>
                                </span>
                            </td>
                            <td data-label="{{ __('suppliers.fields.cnpj') }}" data-sort-value="{{ $supplier->cnpj ?? '' }}" class="whitespace-nowrap tabular-nums">{{ $supplier->formattedCnpj() }}</td>
                            <td data-label="{{ __('suppliers.fields.segments') }}">
                                @php $segmentNames = $supplier->segments()->pluck('name'); @endphp
                                @if ($segmentNames->isEmpty())
                                    <span class="text-ink-muted">{{ __('app.common.none') }}</span>
                                @else
                                    <span class="flex flex-wrap gap-1">
                                        @foreach ($segmentNames as $segmentName)
                                            <span class="chip">{{ $segmentName }}</span>
                                        @endforeach
                                    </span>
                                @endif
                            </td>
                            <td data-label="{{ __('suppliers.fields.primary_contact') }}">
                                @if ($contact)
                                    <span class="flex flex-col">
                                        <span class="font-medium">{{ $contact->name }}</span>
                                        @if ($contact->displayPhone())
                                            @if ($contact->whatsappUrl())
                                                <a href="{{ $contact->whatsappUrl() }}" target="_blank" rel="noopener noreferrer" class="link whitespace-nowrap text-xs tabular-nums" aria-label="{{ __('phones.open_whatsapp') }}: {{ $contact->mobile }}">{{ $contact->mobile }}</a>
                                            @else
                                                <span class="whitespace-nowrap text-xs text-ink-muted tabular-nums">{{ $contact->displayPhone() }}</span>
                                            @endif
                                        @endif
                                    </span>
                                @else
                                    <span class="text-ink-muted">{{ __('suppliers.no_primary_contact') }}</span>
                                @endif
                            </td>
                            <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                <x-row-actions
                                    :edit-url="route('suppliers.show', $supplier)"
                                    :edit-label="$user->can('suppliers.update') ? __('app.actions.edit') : __('app.actions.view')"
                                    :delete-url="$user->can('suppliers.delete') ? route('suppliers.destroy', $supplier) : null"
                                    :confirm="__('suppliers.confirm_delete', ['name' => $supplier->name])"
                                    :name="$supplier->name" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <x-list-footer :paginator="$suppliers" :label="trans_choice('suppliers.count', $suppliers->total(), ['count' => $suppliers->total()])" />
    </section>
</x-layouts.app>

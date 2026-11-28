@php
    use App\Enums\DocumentStatus;
    use App\Enums\Module;
    $user = auth()->user();
@endphp
<x-layouts.app :title="__('documents.title')">
    <x-page-header :title="__('documents.title')" :subtitle="__('documents.subtitle', ['days' => $alertDays])">
        @if ($user->can('documents.export') || $user->can('documents.create'))
            <x-slot:actions>
                @canModule(Module::Documents, 'export')
                    <a href="{{ route('documents.export', $filters) }}" class="btn btn-secondary">{{ __('app.actions.export') }}</a>
                @endcanModule
                @canModule(Module::Documents, 'create')
                    <a href="{{ route('documents.create') }}" class="btn btn-primary">{{ __('documents.new') }}</a>
                @endcanModule
            </x-slot:actions>
        @endif
    </x-page-header>

    {{-- Aba "Específicas de editais" chega no M2. --}}
    <div class="border-b border-line">
        <span class="-mb-px inline-flex min-h-touch items-center border-b-2 border-brand-600 px-1 text-sm font-semibold text-brand-700" aria-current="page">{{ __('documents.tab_general', ['count' => $total]) }}</span>
    </div>

    @if ($expiredCount + $expiringCount > 0)
        <div class="alert alert-err" role="status">
            <p><strong class="font-semibold">{{ __('documents.alert', [
                'expired' => trans_choice('documents.alert_expired', $expiredCount, ['count' => $expiredCount]),
                'expiring' => trans_choice('documents.alert_expiring', $expiringCount, ['count' => $expiringCount]),
            ]) }}</strong></p>
        </div>
    @endif

    <section class="card">
        <form method="GET" action="{{ route('documents.index') }}" class="filter-bar" role="search">
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __('documents.search_placeholder') }}">
            </div>
            <div class="filter-field">
                <label for="status" class="field-label">{{ __('documents.fields.status') }}</label>
                <select id="status" name="status" class="input">
                    <option value="">{{ __('documents.all') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status === DocumentStatus::Expiring ? __('documents.expiring_filter', ['days' => $alertDays]) : $status->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="type" class="field-label">{{ __('documents.fields.type') }}</label>
                <select id="type" name="type" class="input">
                    <option value="">{{ __('documents.all_types') }}</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected(($filters['type'] ?? null) === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ route('documents.index') }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        @if ($documents->isEmpty())
            @if ($filters !== [])
                <x-empty-state :title="__('documents.empty_search')" />
            @else
                <x-empty-state :title="__('documents.empty_title')" :text="__('documents.empty_text')" icon="documents">
                    @canModule(Module::Documents, 'create')
                        <a href="{{ route('documents.create') }}" class="btn btn-primary mt-2">{{ __('documents.new') }}</a>
                    @endcanModule
                </x-empty-state>
            @endif
        @else
            <table class="rtable rtable-wide">
                <thead>
                    <tr>
                        <th scope="col">{{ __('documents.fields.name') }}</th>
                        <th scope="col">{{ __('documents.fields.file') }}</th>
                        <th scope="col">{{ __('documents.fields.valid_until') }}</th>
                        <th scope="col">{{ __('documents.fields.status') }}</th>
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($documents as $document)
                        @php $status = $document->status($company); @endphp
                        <tr>
                            <td data-label="{{ __('documents.fields.name') }}" class="cell-main">
                                <span class="flex min-w-0 flex-col">
                                    <strong class="font-semibold">{{ $document->name }}</strong>
                                    <span class="text-xs text-ink-muted">{{ $document->type->label() }}</span>
                                </span>
                            </td>
                            <td data-label="{{ __('documents.fields.file') }}">
                                <a href="{{ route('documents.download', $document) }}" class="link link-touch break-all font-medium">
                                    {{ $document->original_name }}<span class="sr-only"> ({{ __('documents.download', ['name' => $document->name]) }})</span>
                                </a>
                            </td>
                            <td data-label="{{ __('documents.fields.valid_until') }}" class="whitespace-nowrap tabular-nums">{{ $document->valid_until?->format(__('app.formats.date')) ?? __('documents.indefinite') }}</td>
                            <td data-label="{{ __('documents.fields.status') }}">
                                <span class="badge {{ $status->badgeClass() }} justify-self-start whitespace-nowrap">{{ $document->statusLabel($company) }}</span>
                            </td>
                            <td data-label="{{ __('app.actions.row_actions') }}" class="cell-actions">
                                <x-row-actions
                                    :edit-url="route('documents.edit', $document)"
                                    :edit-label="$user->can('documents.update') ? __('app.actions.edit') : __('app.actions.view')"
                                    :delete-url="$user->can('documents.delete') ? route('documents.destroy', $document) : null"
                                    :confirm="__('documents.confirm_delete', ['name' => $document->name])"
                                    :name="$document->name">
                                    @canModule(Module::Documents, 'update')
                                        <a href="{{ route('documents.edit', $document) }}#file" class="btn btn-secondary">{{ __('documents.replace') }}<span class="sr-only"> {{ $document->name }}</span></a>
                                    @endcanModule
                                </x-row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <x-list-footer :paginator="$documents" :label="trans_choice('documents.count', $documents->total(), ['count' => $documents->total()]).' · '.__('documents.usage', [
            'used' => number_format($usedBytes / 1048576, 1, ',', '.'),
            'quota' => number_format($quotaBytes / 1048576, 0, ',', '.'),
        ])" />
    </section>
</x-layouts.app>

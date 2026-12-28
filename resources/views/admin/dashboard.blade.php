<x-layouts.admin :title="__('admin.companies.title')">
    <x-page-header help="admin_companies" :title="__('admin.companies.title')" :subtitle="__('admin.companies.subtitle')">
        <x-slot:actions>
            <a href="{{ route('admin.pncp.index') }}" class="btn btn-secondary">{{ __('public_notices.admin_status.title') }}</a>
            <a href="{{ route('admin.companies.create') }}" class="btn btn-primary">{{ __('admin.companies.new') }}</a>
        </x-slot:actions>
    </x-page-header>

    <section class="card">
        <form method="GET" action="{{ route('admin.dashboard') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <div class="filter-grow">
                <label for="q" class="field-label">{{ __('app.actions.search') }}</label>
                <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input" placeholder="{{ __('admin.companies.search_placeholder') }}">
            </div>
            <div class="filter-field">
                <label for="status" class="field-label">{{ __('admin.companies.status') }}</label>
                <select x-picker id="status" name="status" class="input">
                    <option value="">{{ __('admin.companies.all_status') }}</option>
                    @foreach (\App\Enums\CompanyStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-field">
                <label for="plan" class="field-label">{{ __('admin.companies.plan') }}</label>
                <select x-picker id="plan" name="plan" class="input">
                    <option value="">{{ __('admin.companies.all_plans') }}</option>
                    @foreach ($planOptions as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['plan'] ?? null) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
            @if ($filters !== [])
                <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.clear') }}</a>
            @endif
        </form>

        <div class="card-header">
            <h2 class="section-title">{{ trans_choice('admin.companies.count', $companies->total(), ['count' => $companies->total()]) }}</h2>
        </div>

        @if ($companies->isEmpty())
            <div class="flex flex-col items-center gap-2 px-4 py-12 text-center">
                @if ($filters !== [])
                    <p class="font-semibold">{{ __('admin.companies.empty_search') }}</p>
                @else
                    <p class="font-semibold">{{ __('admin.companies.empty_title') }}</p>
                    <p class="text-sm text-ink-muted">{{ __('admin.companies.empty_text') }}</p>
                @endif
            </div>
        @else
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.companies.name') }}</th>
                        <th scope="col">{{ __('admin.companies.users') }}</th>
                        <th scope="col">{{ __('admin.companies.plan') }}</th>
                        <th scope="col">{{ __('admin.companies.status') }}</th>
                        <th scope="col">{{ __('admin.companies.expires_at') }}</th>
                        <th scope="col" class="cell-actions"><span class="sr-only">{{ __('app.actions.row_actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($companies as $company)
                        <tr>
                            <td data-label="{{ __('admin.companies.name') }}">
                                <span class="flex flex-col">
                                    <strong class="font-semibold">{{ $company->name }}</strong>
                                    <span class="whitespace-nowrap text-xs tabular-nums text-ink-muted">{{ $company->formattedCnpj() }}</span>
                                    <span class="text-xs text-ink-muted">{{ $company->legal_name }}</span>
                                </span>
                            </td>
                            <td data-label="{{ __('admin.companies.users') }}" class="tabular-nums">{{ $company->users_count }}</td>
                            <td data-label="{{ __('admin.companies.plan') }}">{{ $planOptions[$planOf[$company->getKey()]] ?? '' }}</td>
                            <td data-label="{{ __('admin.companies.status') }}">
                                <span @class(['badge justify-self-start', 'badge-success' => $company->isActive(), 'badge-warning' => ! $company->isActive()])>{{ $company->status->label() }}</span>
                            </td>
                            <td data-label="{{ __('admin.companies.expires_at') }}" class="whitespace-nowrap">
                                @php($expiry = $expiries[$company->getKey()] ?? null)
                                @if ($expiry === null)
                                    <span class="text-ink-muted">{{ __('admin.companies.no_expiry') }}</span>
                                @else
                                    <span class="flex flex-col items-start gap-1">
                                        <span class="tabular-nums">{{ $expiry['date'] }}</span>
                                        <span @class(['badge', 'badge-success' => $expiry['tone'] === 'success', 'badge-warning' => $expiry['tone'] === 'warning', 'badge-danger' => $expiry['tone'] === 'danger'])>{{ $expiry['label'] }}</span>
                                    </span>
                                @endif
                            </td>
                            <td class="cell-actions">
                                <x-row-actions :edit-url="route('admin.companies.edit', $company)" :name="$company->name">
                                    @if ($company->isActive())
                                        <x-confirm-form :action="route('admin.companies.status', $company)" method="PATCH" :confirm="__('admin.companies.confirm_suspend', ['name' => $company->name])">
                                            <input type="hidden" name="status" value="suspended">
                                            <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('admin.companies.suspend') }}<span class="sr-only"> {{ $company->name }}</span></button>
                                        </x-confirm-form>
                                    @else
                                        <x-confirm-form :action="route('admin.companies.status', $company)" method="PATCH" :confirm="__('admin.companies.confirm_reactivate', ['name' => $company->name])">
                                            <input type="hidden" name="status" value="active">
                                            <button type="submit" class="btn btn-secondary">{{ __('admin.companies.reactivate') }}<span class="sr-only"> {{ $company->name }}</span></button>
                                        </x-confirm-form>
                                    @endif
                                </x-row-actions>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($companies->hasPages())
                <div class="px-4 py-3 sm:px-5">
                    {{ $companies->links('components.pagination') }}
                </div>
            @endif
        @endif
    </section>
</x-layouts.admin>

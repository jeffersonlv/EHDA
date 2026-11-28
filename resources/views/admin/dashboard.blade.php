<x-layouts.admin :title="__('admin.companies.title')">
    <x-page-header :title="__('admin.companies.title')" :subtitle="__('admin.companies.subtitle')" />

    <section class="card">
        <div class="card-header">
            <h2 class="section-title">{{ trans_choice('admin.companies.count', $companies->total(), ['count' => $companies->total()]) }}</h2>
        </div>

        @if ($companies->isEmpty())
            <div class="flex flex-col items-center gap-2 px-4 py-12 text-center">
                <p class="font-semibold">{{ __('admin.companies.empty_title') }}</p>
                <p class="text-sm text-ink-muted">{{ __('admin.companies.empty_text') }}</p>
            </div>
        @else
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.companies.name') }}</th>
                        <th scope="col">{{ __('admin.companies.cnpj') }}</th>
                        <th scope="col">{{ __('admin.companies.users') }}</th>
                        <th scope="col">{{ __('admin.companies.status') }}</th>
                        <th scope="col">{{ __('admin.companies.created_at') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($companies as $company)
                        <tr>
                            <td data-label="{{ __('admin.companies.name') }}">
                                <span class="flex flex-col">
                                    <strong class="font-semibold">{{ $company->name }}</strong>
                                    <span class="text-xs text-ink-muted">{{ $company->legal_name }}</span>
                                </span>
                            </td>
                            <td data-label="{{ __('admin.companies.cnpj') }}" class="whitespace-nowrap tabular-nums">{{ $company->formattedCnpj() }}</td>
                            <td data-label="{{ __('admin.companies.users') }}" class="tabular-nums">{{ $company->users_count }}</td>
                            <td data-label="{{ __('admin.companies.status') }}">
                                <span @class(['badge justify-self-start', 'badge-success' => $company->isActive(), 'badge-warning' => ! $company->isActive()])>{{ $company->status->label() }}</span>
                            </td>
                            <td data-label="{{ __('admin.companies.created_at') }}" class="whitespace-nowrap tabular-nums">{{ $company->created_at->timezone($timezone)->format(__('app.formats.date')) }}</td>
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

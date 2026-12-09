@php
    $editing = $company->exists;
    $title = $editing ? __('admin.companies.edit_title') : __('admin.companies.new_title');
@endphp
<x-layouts.admin :title="$title">
    <x-page-header :title="$title" :subtitle="$editing ? $company->name : __('app.common.required_hint')" />

    @if ($editing)
        <x-settings.tabs active="company" :routes="new \App\Support\SettingsRoutes($company)" />
    @endif

    <form method="POST" action="{{ $editing ? route('admin.companies.update', $company) : route('admin.companies.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="card">
            <div class="card-body form-grid">
                <x-form.input name="name" :label="__('admin.companies.fields.name')" :value="old('name', $company->name)" required maxlength="120" />
                <x-form.input name="legal_name" :label="__('admin.companies.fields.legal_name')" :value="old('legal_name', $company->legal_name)" required maxlength="190" />
                @if ($editing)
                    <div class="span-full min-w-0">
                        <p class="field-label">{{ __('admin.companies.fields.cnpj') }}</p>
                        <p class="mt-1.5 text-sm tabular-nums">{{ $company->formattedCnpj() }}</p>
                        <p class="field-hint">{{ __('admin.companies.cnpj_locked') }}</p>
                    </div>
                @else
                    <x-form.input name="cnpj" class="span-full" :label="__('admin.companies.fields.cnpj')" :value="old('cnpj')" required maxlength="20" autocomplete="off" />
                    <x-form.input name="admin_name" :label="__('admin.companies.fields.admin_name')" :value="old('admin_name')" required maxlength="120" autocomplete="off" />
                    <x-form.input name="admin_email" type="email" :label="__('admin.companies.fields.admin_email')" :value="old('admin_email')" required maxlength="190" autocomplete="off" :hint="__('admin.companies.admin_hint')" />
                    <x-form.select name="plan" class="span-full" :label="__('plans.fields.plan')" required :options="collect(\App\Services\Plans\PlanManager::ORDER)->mapWithKeys(fn ($p) => [$p => config('plans.plans.'.$p.'.label')])->all()" :value="old('plan')" :placeholder="__('plans.fields.plan')" />
                @endif
            </div>
        </section>

        <x-form-actions>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary">{{ __('app.actions.cancel') }}</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? __('admin.companies.save') : __('admin.companies.create_save') }}</button>
        </x-form-actions>
    </form>

    @if ($editing)
        <section class="card" aria-labelledby="company-plan-title">
            <div class="card-body form-grid">
                <h2 id="company-plan-title" class="section-title span-full">{{ __('plans.admin.title') }}</h2>
                <p class="span-full text-sm">{{ __('plans.admin.current', ['plan' => $currentPlanLabel]) }}</p>
                @if ($manualEndsOn)
                    <p class="span-full text-sm text-ink-muted">{{ __('plans.admin.ends_on', ['date' => \Carbon\CarbonImmutable::parse($manualEndsOn)->format('d/m/Y')]) }}</p>
                @endif
                <form method="POST" action="{{ route('admin.companies.plan', $company) }}" class="span-full form-grid" novalidate>
                    @csrf
                    <x-form.select name="plan" :label="__('plans.fields.plan')" required :options="$planOptions" :value="$currentPlan" />
                    <x-form.input name="ends_on" type="date" :label="__('plans.admin.ends_on_label')" :hint="__('plans.admin.ends_on_hint')" />
                    <x-form.select name="billing_mode" :label="__('finance.billing.mode')" :options="['charge' => __('finance.billing.charge'), 'exempt' => __('finance.billing.exempt')]" value="charge" />
                    <x-form.select name="billing_cycle" :label="__('finance.billing.cycle')" :options="collect(\App\Support\Finance\BillingCycle::CYCLES)->mapWithKeys(fn ($c) => [$c => __('finance.cycles.'.$c)])->all()" value="monthly" />
                    <x-form.input name="amount" :label="__('finance.billing.amount')" :hint="__('finance.billing.amount_hint')" inputmode="decimal" />
                    <x-form.input name="exempt_reason" :label="__('finance.billing.exempt_reason')" maxlength="255" />
                    <x-form-actions>
                        <button type="submit" class="btn btn-primary">{{ __('plans.admin.save') }}</button>
                    </x-form-actions>
                </form>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h2 class="section-title">{{ __('admin.companies.admins_title') }}</h2>
            </div>
            <ul class="divide-y divide-line-soft">
                @foreach ($admins as $adminUser)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-5">
                        <span class="flex min-w-0 flex-col">
                            <strong class="font-semibold">{{ $adminUser->name }}</strong>
                            <span class="break-all text-xs text-ink-muted">{{ $adminUser->email }}</span>
                        </span>
                        <x-confirm-form :action="route('admin.companies.admin-password', [$company, $adminUser->uuid])" :confirm="__('admin.companies.confirm_reissue', ['name' => $adminUser->name])">
                            <button type="submit" class="btn btn-secondary">{{ __('admin.companies.reissue') }}<span class="sr-only"> {{ $adminUser->name }}</span></button>
                        </x-confirm-form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.admin>

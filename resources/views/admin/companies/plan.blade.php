<x-layouts.admin :title="__('plans.admin.title')">
    <x-page-header :title="__('plans.admin.title')" :subtitle="$company->name" />

    <x-settings.tabs active="plan" :routes="new \App\Support\SettingsRoutes($company)" />

    <div class="flex flex-col gap-5">
        <section class="card" aria-labelledby="company-plan-title">
            <div class="card-body form-grid">
                <h2 id="company-plan-title" class="section-title span-full">{{ __('plans.admin.title') }}</h2>
                <p class="span-full text-sm">{{ __('plans.admin.current', ['plan' => $currentPlanLabel]) }}</p>
                @if ($trialEndsOn)
                    <p class="span-full text-sm">{{ __('finance.trial.until', ['date' => \Carbon\CarbonImmutable::parse($trialEndsOn)->format('d/m/Y')]) }}</p>
                @endif
                @if ($scheduledPlan)
                    <p class="span-full text-sm">{{ __('finance.trial.scheduled', ['plan' => $scheduledPlan]) }}</p>
                @endif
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
    </div>
</x-layouts.admin>

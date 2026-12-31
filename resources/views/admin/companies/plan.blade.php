<x-layouts.admin :title="__('plans.admin.title')">
    <x-page-header help="admin_company_plan" :title="__('plans.admin.title')" :subtitle="$company->name" />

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

        @if ($cancelable)
            <section class="card" aria-labelledby="company-plan-cancel-title">
                <div class="card-body form-grid">
                    <h2 id="company-plan-cancel-title" class="section-title span-full">{{ __('plans.admin.cancel.title') }}</h2>
                    <p class="span-full text-sm text-ink-muted">{{ __('plans.admin.cancel.help') }}</p>
                    <x-confirm-form :action="route('admin.companies.plan.cancel', $company)" class="span-full form-grid" :confirm="__('plans.admin.cancel.confirm')">
                        <x-form.input name="reason" :label="__('plans.admin.cancel.reason')" :hint="__('plans.admin.cancel.reason_hint')" required maxlength="255" />
                        <x-form-actions>
                            <button type="submit" class="btn btn-secondary text-danger-fg">{{ __('plans.admin.cancel.button') }}</button>
                        </x-form-actions>
                    </x-confirm-form>
                </div>
            </section>
        @endif

        <section class="card" aria-labelledby="company-plan-history-title">
            <div class="card-header">
                <h2 id="company-plan-history-title" class="section-title">{{ __('plans.admin.history') }}</h2>
            </div>
            @if ($history->isEmpty())
                <p class="px-4 py-6 text-sm text-ink-muted sm:px-5">{{ __('plans.admin.history_empty') }}</p>
            @else
                <table class="rtable">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('plans.admin.history_date') }}</th>
                            <th scope="col">{{ __('plans.admin.history_event') }}</th>
                            <th scope="col">{{ __('plans.admin.history_plan') }}</th>
                            <th scope="col">{{ __('plans.admin.history_until') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $row)
                            <tr>
                                <td data-label="{{ __('plans.admin.history_date') }}" class="whitespace-nowrap tabular-nums">{{ $row['date'] }}</td>
                                <td data-label="{{ __('plans.admin.history_event') }}">
                                    {{ $row['event'] }}
                                    @if ($row['reason'])
                                        <span class="block text-xs text-ink-muted">{{ $row['reason'] }}</span>
                                    @endif
                                </td>
                                <td data-label="{{ __('plans.admin.history_plan') }}">{{ $row['plan'] }}</td>
                                <td data-label="{{ __('plans.admin.history_until') }}" class="whitespace-nowrap tabular-nums">{{ $row['until'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        @php($addons = app(\App\Services\Addons\ModuleActivation::class))
        @foreach ($addons->catalog() as $moduleKey => $definition)
            @php($on = $addons->isActive($company, $moduleKey))
            <section class="card" aria-labelledby="addon-{{ $moduleKey }}-title">
                <div class="card-body form-grid">
                    <h2 id="addon-{{ $moduleKey }}-title" class="section-title span-full">{{ $definition['label'] }}</h2>
                    <p class="span-full text-sm">
                        {{ $on ? __('public_notices.admin.state_on') : __('public_notices.admin.state_off') }}
                        · {{ $addons->pricing($company, $moduleKey)['label'] }}
                    </p>
                    <form method="post" action="{{ route('admin.companies.plan.modules', [$company, $moduleKey]) }}" class="span-full">
                        @csrf
                        <input type="hidden" name="active" value="{{ $on ? '0' : '1' }}">
                        <button type="submit" class="btn {{ $on ? 'btn-danger' : 'btn-primary' }}">
                            {{ $on ? __('public_notices.admin.deactivate') : __('public_notices.admin.activate') }}
                        </button>
                    </form>
                </div>
            </section>
        @endforeach
    </div>
</x-layouts.admin>

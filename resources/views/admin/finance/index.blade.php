@php
    use App\Support\Finance\Money;
    $m = fn (int $cents) => Money::brl($cents);
    $bp = fn (int $bp) => Money::percentBp($bp);
    $mv = $summary['movements'];
    $tab = in_array(request('tab'), ['resumo', 'projecao', 'assinaturas', 'lancamentos'], true) ? request('tab') : 'resumo';
@endphp
<x-layouts.admin :title="__('finance.title')">
    <x-page-header help="admin_finance" :title="__('finance.title')" :subtitle="__('finance.subtitle')">
        <x-slot:actions>
            <a href="{{ route('admin.finance.expenses') }}" class="btn btn-secondary">{{ __('finance.expenses.nav') }}</a>
            <a href="{{ route('admin.finance.index', ['format' => 'csv']) }}" class="btn btn-secondary">{{ __('finance.subscriptions.csv') }}</a>
        </x-slot:actions>
    </x-page-header>

    <nav class="tabs" aria-label="{{ __('finance.tabs.label') }}">
        <a href="{{ route('admin.finance.index', ['month' => $month, 'tab' => 'resumo']) }}" class="tab" @if ($tab === 'resumo') aria-current="page" @endif>{{ __('finance.tabs.summary') }}</a>
        <a href="{{ route('admin.finance.index', ['month' => $month, 'tab' => 'projecao']) }}" class="tab" @if ($tab === 'projecao') aria-current="page" @endif>{{ __('finance.tabs.projection') }}</a>
        <a href="{{ route('admin.finance.index', ['month' => $month, 'tab' => 'assinaturas']) }}" class="tab" @if ($tab === 'assinaturas') aria-current="page" @endif>{{ __('finance.tabs.subscriptions') }}</a>
        <a href="{{ route('admin.finance.index', ['month' => $month, 'tab' => 'lancamentos']) }}" class="tab" @if ($tab === 'lancamentos') aria-current="page" @endif>{{ __('finance.tabs.launches') }}</a>
    </nav>

    @if ($tab === 'resumo')
    <section class="card">
        <form method="GET" action="{{ route('admin.finance.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <input type="hidden" name="tab" value="resumo">
            <div class="filter-field">
                <label for="month" class="field-label">{{ __('finance.month') }}</label>
                <input id="month" name="month" type="month" value="{{ $month }}" class="input">
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('app.actions.filter') }}</button>
        </form>
    </section>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-6" aria-label="{{ __('finance.cards.label') }}">
        <div class="card p-4"><p class="text-xs text-ink-muted">{{ __('finance.cards.mrr') }}</p><p class="text-xl font-semibold tabular-nums">{{ $m($summary['mrr_end']) }}</p></div>
        <div class="card p-4"><p class="text-xs text-ink-muted">{{ __('finance.cards.arr') }}</p><p class="text-xl font-semibold tabular-nums">{{ $m($summary['arr']) }}</p></div>
        <div class="card p-4"><p class="text-xs text-ink-muted">{{ __('finance.cards.active') }}</p><p class="text-xl font-semibold tabular-nums">{{ $summary['active_companies'] }}</p></div>
        <div class="card p-4"><p class="text-xs text-ink-muted">{{ __('finance.cards.trialing') }}</p><p class="text-xl font-semibold tabular-nums">{{ $counts['trialing'] }}</p></div>
        <div class="card p-4"><p class="text-xs text-ink-muted">{{ __('finance.cards.past_due') }}</p><p class="text-xl font-semibold tabular-nums">{{ $counts['past_due'] }}</p></div>
        <div class="card p-4"><p class="text-xs text-ink-muted">{{ __('finance.cards.ticket') }}</p><p class="text-xl font-semibold tabular-nums">{{ $m($summary['ticket']) }}</p></div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.result.title', ['month' => $month]) }}</h2></div>
        <table class="rtable">
            <tbody>
                <tr><th scope="row">{{ __('finance.result.gross') }}</th><td class="tabular-nums">{{ $m($summary['realized']) }}</td></tr>
                <tr><th scope="row">{{ __('finance.result.fee') }}</th><td class="tabular-nums">− {{ $m($summary['fee']) }}</td></tr>
                <tr><th scope="row">{{ __('finance.result.tax', ['rate' => $bp($summary['tax_rate_bp'])]) }}</th><td class="tabular-nums">− {{ $m($summary['tax']) }}</td></tr>
                <tr><th scope="row">{{ __('finance.result.expenses') }}</th><td class="tabular-nums">− {{ $m($summary['expenses']) }}</td></tr>
                <tr><th scope="row" class="font-semibold">{{ __('finance.result.net') }}</th><td class="tabular-nums font-semibold">{{ $m($summary['net']) }}</td></tr>
                <tr><th scope="row">{{ __('finance.result.before_investments') }}</th><td class="tabular-nums">{{ $m($summary['net_before_investments']) }}</td></tr>
            </tbody>
        </table>
        <p class="px-4 pb-4 text-xs text-ink-muted">{{ __('finance.result.note') }}</p>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.movements.title') }}</h2></div>
        <table class="rtable">
            <tbody>
                <tr><th scope="row">{{ __('finance.movements.new') }}</th><td class="tabular-nums">{{ $m($mv['new']) }}</td></tr>
                <tr><th scope="row">{{ __('finance.movements.expansion') }}</th><td class="tabular-nums">{{ $m($mv['expansion']) }}</td></tr>
                <tr><th scope="row">{{ __('finance.movements.contraction') }}</th><td class="tabular-nums">{{ $m($mv['contraction']) }}</td></tr>
                <tr><th scope="row">{{ __('finance.movements.churn') }}</th><td class="tabular-nums">{{ $m($mv['churn']) }}</td></tr>
                <tr><th scope="row" class="font-semibold">{{ __('finance.movements.delta') }}</th><td class="tabular-nums font-semibold">{{ $m($mv['delta']) }}</td></tr>
                <tr><th scope="row">{{ __('finance.movements.churn_rate') }}</th><td class="tabular-nums">{{ $bp($summary['churn_count_bp']) }} · {{ $bp($summary['churn_mrr_bp']) }}</td></tr>
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.history.title') }}</h2></div>
        <table class="rtable">
            <thead>
                <tr>
                    <th scope="col">{{ __('finance.history.month') }}</th>
                    <th scope="col">{{ __('finance.cards.mrr') }}</th>
                    <th scope="col">{{ __('finance.history.realized') }}</th>
                    <th scope="col">{{ __('finance.result.net') }}</th>
                    <th scope="col">{{ __('finance.history.churn') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($history as $row)
                    <tr>
                        <td data-label="{{ __('finance.history.month') }}" class="tabular-nums">{{ $row['month'] }}</td>
                        <td data-label="{{ __('finance.cards.mrr') }}" class="tabular-nums">{{ $m($row['mrr_end']) }}</td>
                        <td data-label="{{ __('finance.history.realized') }}" class="tabular-nums">{{ $m($row['realized']) }}</td>
                        <td data-label="{{ __('finance.result.net') }}" class="tabular-nums">{{ $m($row['net']) }}</td>
                        <td data-label="{{ __('finance.history.churn') }}" class="tabular-nums">{{ $bp($row['churn_mrr_bp']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.breakdown.title') }}</h2></div>
        <div class="grid gap-4 p-4 md:grid-cols-2">
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('plans.fields.plan') }}</th>
                        <th scope="col">{{ __('finance.cards.mrr') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($summary['by_plan'] as $plan => $value)
                        <tr>
                            <td data-label="{{ __('plans.fields.plan') }}">{{ config("plans.plans.{$plan}.label", $plan) }}</td>
                            <td data-label="{{ __('finance.cards.mrr') }}" class="tabular-nums">{{ $m($value) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="text-ink-muted">{{ __('finance.breakdown.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('finance.billing.cycle') }}</th>
                        <th scope="col">{{ __('finance.breakdown.companies') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($summary['by_cycle'] as $cycle => $count)
                        <tr>
                            <td data-label="{{ __('finance.billing.cycle') }}">{{ __('finance.cycles.'.$cycle) }}</td>
                            <td data-label="{{ __('finance.breakdown.companies') }}" class="tabular-nums">{{ $count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="text-ink-muted">{{ __('finance.breakdown.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif

    @if ($tab === 'projecao')
    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.projection.title') }}</h2></div>
        <form method="GET" action="{{ route('admin.finance.index') }}" class="filter-bar" role="search" x-data="filterBar" :data-collapsed="isCollapsed()">
            <x-filter-toggle />
            <input type="hidden" name="month" value="{{ $month }}">
            <input type="hidden" name="tab" value="projecao">
            <div class="filter-field">
                <label for="churn_bp" class="field-label">{{ __('finance.projection.churn') }}</label>
                <input id="churn_bp" name="churn_bp" type="number" min="0" max="10000" value="{{ $projection['premises']['churn_bp'] }}" class="input" aria-describedby="churn_hint">
                <p id="churn_hint" class="text-xs text-ink-muted">{{ __('finance.projection.churn_hint') }}</p>
            </div>
            <div class="filter-field">
                <label for="new_per_month" class="field-label">{{ __('finance.projection.new') }}</label>
                <input id="new_per_month" name="new_per_month" type="number" min="0" max="1000" value="{{ $projection['premises']['new_per_month'] }}" class="input">
            </div>
            <button type="submit" class="btn btn-secondary max-sm:flex-1">{{ __('finance.projection.apply') }}</button>
        </form>
        <p class="px-4 pt-2 text-sm text-ink-muted">{{ __('finance.projection.cash_note') }}</p>
        <p class="px-4 text-sm text-ink-muted">{{ __('finance.projection.premises', ['ticket' => $m($projection['premises']['ticket']), 'start' => $m($projection['premises']['start_mrr'])]) }}</p>
        <table class="rtable">
            <thead>
                <tr>
                    <th scope="col">{{ __('finance.history.month') }}</th>
                    <th scope="col">{{ __('finance.projection.contracted') }}</th>
                    <th scope="col">{{ __('finance.projection.base') }}</th>
                    <th scope="col">{{ __('finance.projection.net_base') }}</th>
                    <th scope="col">{{ __('finance.projection.cash') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($projection['labels'] as $i => $label)
                    <tr>
                        <td data-label="{{ __('finance.history.month') }}" class="tabular-nums">{{ $label }}</td>
                        <td data-label="{{ __('finance.projection.contracted') }}" class="tabular-nums">{{ $m($projection['contracted'][$i]) }}</td>
                        <td data-label="{{ __('finance.projection.base') }}" class="tabular-nums">{{ $m($projection['base'][$i]) }}</td>
                        <td data-label="{{ __('finance.projection.net_base') }}" class="tabular-nums">{{ $m($projection['net_base'][$i]) }}</td>
                        <td data-label="{{ __('finance.projection.cash') }}" class="tabular-nums">{{ $m($projection['cash'][$i]) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
    @endif

    @if ($tab === 'assinaturas')
    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.subscriptions.title') }}</h2></div>
        <table class="rtable">
            <thead>
                <tr>
                    <th scope="col">{{ __('admin.companies.name') }}</th>
                    <th scope="col">{{ __('plans.fields.plan') }}</th>
                    <th scope="col">{{ __('finance.billing.cycle') }}</th>
                    <th scope="col">{{ __('finance.billing.amount') }}</th>
                    <th scope="col">{{ __('finance.subscriptions.origin') }}</th>
                    <th scope="col">{{ __('finance.subscriptions.status') }}</th>
                    <th scope="col">{{ __('finance.subscriptions.next_charge') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($subscriptions as $row)
                    <tr>
                        <td data-label="{{ __('admin.companies.name') }}">{{ $row['company'] }}</td>
                        <td data-label="{{ __('plans.fields.plan') }}">{{ config("plans.plans.{$row['plan']}.label", $row['plan']) }}</td>
                        <td data-label="{{ __('finance.billing.cycle') }}">{{ $row['billing_mode'] === 'exempt' ? __('finance.billing.exempt') : __('finance.cycles.'.$row['cycle']) }}</td>
                        <td data-label="{{ __('finance.billing.amount') }}" class="tabular-nums">{{ $row['billing_mode'] === 'exempt' ? '—' : $m($row['amount_cents']) }}</td>
                        <td data-label="{{ __('finance.subscriptions.origin') }}">{{ $row['source'] === 'stripe' ? __('finance.subscriptions.origin_stripe') : __('finance.subscriptions.origin_manual') }}</td>
                        <td data-label="{{ __('finance.subscriptions.status') }}">{{ $row['status'] }}</td>
                        <td data-label="{{ __('finance.subscriptions.next_charge') }}" class="tabular-nums">{{ $row['next_charge'] ? \Illuminate\Support\Carbon::parse($row['next_charge'])->format('d/m/Y') : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.risk.title') }}</h2></div>
        @if ($atRisk === [])
            <p class="px-4 py-6 text-sm text-ink-muted">{{ __('finance.risk.empty') }}</p>
        @else
            <table class="rtable">
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.companies.name') }}</th>
                        <th scope="col">{{ __('plans.fields.plan') }}</th>
                        <th scope="col">{{ __('finance.risk.days') }}</th>
                        <th scope="col">{{ __('finance.cards.mrr') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($atRisk as $row)
                        <tr>
                            <td data-label="{{ __('admin.companies.name') }}">{{ $row['company'] }}</td>
                            <td data-label="{{ __('plans.fields.plan') }}">{{ $row['plan'] }}</td>
                            <td data-label="{{ __('finance.risk.days') }}" class="tabular-nums">{{ $row['days_late'] }}</td>
                            <td data-label="{{ __('finance.cards.mrr') }}" class="tabular-nums">{{ $m($row['mrr']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.prices.title') }}</h2></div>
        <form method="POST" action="{{ route('admin.finance.prices.update') }}" class="flex flex-col gap-4 p-4" novalidate>
            @csrf
            @method('PUT')
            <p class="text-sm text-ink-muted">{{ __('finance.prices.hint') }}</p>
            <div class="overflow-x-auto">
                <table class="rtable">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('plans.fields.plan') }}</th>
                            @foreach (\App\Support\Finance\BillingCycle::CYCLES as $cycle)
                                <th scope="col">{{ __('finance.cycles.'.$cycle) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (\App\Services\Plans\PlanManager::ORDER as $plan)
                            <tr>
                                <td data-label="{{ __('plans.fields.plan') }}">{{ config("plans.plans.{$plan}.label", $plan) }}</td>
                                @foreach (\App\Support\Finance\BillingCycle::CYCLES as $cycle)
                                    <td data-label="{{ __('finance.cycles.'.$cycle) }}">
                                        <label class="sr-only" for="price-{{ $plan }}-{{ $cycle }}">{{ config("plans.plans.{$plan}.label", $plan) }} · {{ __('finance.cycles.'.$cycle) }}</label>
                                        <input id="price-{{ $plan }}-{{ $cycle }}" name="prices[{{ $plan }}][{{ $cycle }}]" inputmode="decimal" class="input tabular-nums" value="{{ number_format($prices[$plan][$cycle] / 100, 2, ',', '') }}">
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-form-actions>
                <button type="submit" class="btn btn-primary">{{ __('finance.prices.save') }}</button>
            </x-form-actions>
        </form>
    </section>

    <section class="card">
        <form method="POST" action="{{ route('admin.finance.alerts.update') }}" class="flex flex-col gap-2 p-4" novalidate>
            @csrf
            @method('PUT')
            <label class="flex min-h-touch items-start gap-3 text-sm lg:min-h-[2.5rem]">
                <input type="checkbox" role="switch" class="checkbox mt-0.5" name="finance_alerts_mail" value="1" @checked(auth()->user()->finance_alerts_mail)>
                <span>
                    <span class="block font-semibold">{{ __('finance.alerts.switch') }}</span>
                    <span class="block text-ink-muted">{{ __('finance.alerts.switch_hint') }}</span>
                </span>
            </label>
            <div><button type="submit" class="btn btn-secondary">{{ __('finance.alerts.save') }}</button></div>
        </form>
    </section>
    @endif

    @if ($tab === 'lancamentos')
    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.payments.title') }}</h2></div>
        <form method="POST" action="{{ route('admin.finance.payments.store') }}" class="form-grid p-4" novalidate>
            @csrf
            <x-form.select name="company" :label="__('finance.payments.company')" required :options="$companies->mapWithKeys(fn ($c) => [$c->uuid => $c->name])->all()" />
            <x-form.input name="amount" :label="__('finance.payments.amount')" required inputmode="decimal" />
            <x-form.input name="fee" :label="__('finance.payments.fee')" inputmode="decimal" :hint="__('finance.payments.fee_hint')" />
            <x-form.input name="paid_at" type="date" :label="__('finance.payments.paid_at')" required />
            <x-form-actions>
                <button type="submit" class="btn btn-primary">{{ __('finance.payments.save') }}</button>
            </x-form-actions>
        </form>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="section-title">{{ __('finance.tax.title') }}</h2></div>
        <form method="POST" action="{{ route('admin.finance.tax.store') }}" class="form-grid p-4" novalidate>
            @csrf
            <x-form.input name="rate" :label="__('finance.tax.rate')" required inputmode="decimal" :hint="__('finance.tax.rate_hint')" />
            <x-form.input name="effective_from" type="date" :label="__('finance.tax.effective_from')" required />
            <x-form-actions>
                <button type="submit" class="btn btn-primary">{{ __('finance.tax.save') }}</button>
            </x-form-actions>
        </form>
        @if ($taxRules->isNotEmpty())
            <ul class="divide-y divide-line-soft">
                @foreach ($taxRules as $rule)
                    <li class="px-4 py-3 text-sm tabular-nums">{{ $rule->effective_from->format('d/m/Y') }} · {{ $bp($rule->rate_bp) }}</li>
                @endforeach
            </ul>
        @endif
    </section>
    @endif
</x-layouts.admin>

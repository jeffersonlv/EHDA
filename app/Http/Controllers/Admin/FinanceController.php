<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\PlanPrice;
use App\Models\PlatformExpense;
use App\Models\PlatformPayment;
use App\Models\PlatformTaxRule;
use App\Models\Subscription;
use App\Services\Finance\FinanceReport;
use App\Services\Plans\PlanManager;
use App\Support\BrazilianNumber;
use App\Support\Finance\BillingCycle;
use App\Support\Finance\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Financeiro da plataforma (A06): só o admin da plataforma (rotas em routes/admin.php). Números agregados;
 * nenhum dado de conteúdo das empresas aparece aqui. Lançamentos são somente inclusão (RF6, RF13).
 */
class FinanceController extends Controller
{
    public function __construct(private readonly FinanceReport $report) {}

    public function index(Request $request): View|StreamedResponse
    {
        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'churn_bp' => ['nullable', 'integer', 'between:0,10000'],
            'new_per_month' => ['nullable', 'integer', 'between:0,1000'],
            'format' => ['nullable', Rule::in(['csv'])],
        ]);

        $now = CarbonImmutable::now('UTC');
        $month = $data['month'] ?? $now->format('Y-m');

        if (($data['format'] ?? null) === 'csv') {
            return $this->subscriptionsCsv($now);
        }

        AuditLog::record('platform.finance_viewed', null, ['month' => $month]);

        $prices = [];
        foreach (PlanManager::ORDER as $plan) {
            foreach (BillingCycle::CYCLES as $cycle) {
                $prices[$plan][$cycle] = PlanManager::listPriceCents($plan, $cycle);
            }
        }

        return view('admin.finance.index', [
            'month' => $month,
            'summary' => $this->report->month($month),
            'history' => $this->report->history(12, $now),
            'atRisk' => $this->report->atRisk($now),
            'projection' => $this->report->projection($now, $data['churn_bp'] ?? null, $data['new_per_month'] ?? null),
            'subscriptions' => $this->subscriptionRows(),
            'counts' => $this->liveCounts(),
            'taxRules' => PlatformTaxRule::query()->orderByDesc('effective_from')->limit(10)->get(),
            'companies' => Company::query()->orderBy('name')->get(['id', 'uuid', 'name']),
            'categories' => PlatformExpense::CATEGORIES,
            'prices' => $prices,
        ]);
    }

    /** Tabela de preços de lista (A06). Só vale para assinaturas criadas ou trocadas depois. */
    public function updatePrices(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (PlanManager::ORDER as $plan) {
            foreach (BillingCycle::CYCLES as $cycle) {
                $rules["prices.{$plan}.{$cycle}"] = ['nullable', 'string', 'max:20'];
            }
        }

        $data = $request->validate($rules);
        $changes = [];

        foreach (PlanManager::ORDER as $plan) {
            foreach (BillingCycle::CYCLES as $cycle) {
                $raw = $data['prices'][$plan][$cycle] ?? null;

                if ($raw === null || $raw === '') {
                    continue;
                }

                $cents = $this->cents((string) $raw, "prices.{$plan}.{$cycle}");
                $current = PlanManager::listPriceCents($plan, $cycle);

                if ($cents === $current) {
                    continue;
                }

                PlanPrice::query()->updateOrCreate(
                    ['plan' => $plan, 'cycle' => $cycle],
                    ['amount_cents' => $cents, 'updated_by' => $request->user()->getKey()],
                );
                $changes[] = ['plan' => $plan, 'cycle' => $cycle, 'before' => $current, 'after' => $cents];
            }
        }

        if ($changes !== []) {
            AuditLog::record('platform.plan_prices_changed', null, ['changes' => $changes]);
        }

        return back()->with('status', __('finance.prices.flash.saved'));
    }

    /** Switch do alerta por e-mail, por usuário (RF15). Desligado por padrão. */
    public function alertPreference(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('finance_alerts_mail');
        $user = $request->user();
        $user->forceFill(['finance_alerts_mail' => $enabled])->save();

        AuditLog::record('platform.finance_alerts_toggled', null, ['enabled' => $enabled]);

        return back()->with('status', __($enabled ? 'finance.alerts.flash.on' : 'finance.alerts.flash.off'));
    }

    public function expenses(): View
    {
        return view('admin.finance.expenses', [
            'expenses' => PlatformExpense::query()->orderByDesc('incurred_on')->orderByDesc('id')->paginate(25),
            'categories' => PlatformExpense::CATEGORIES,
            'recurrences' => PlatformExpense::RECURRENCES,
        ]);
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(PlatformExpense::CATEGORIES)],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'string', 'max:20'],
            'incurred_on' => ['required', 'date_format:Y-m-d'],
            'recurrence' => ['required', Rule::in(PlatformExpense::RECURRENCES)],
            'recurs_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:incurred_on'],
        ]);

        $cents = $this->cents($data['amount'], 'amount');

        if ($data['recurrence'] === 'once' && ! empty($data['recurs_until'])) {
            throw ValidationException::withMessages(['recurs_until' => __('finance.expenses.until_needs_recurrence')]);
        }

        $expense = PlatformExpense::query()->create([
            'category' => $data['category'],
            'description' => $data['description'],
            'amount_cents' => $cents,
            'incurred_on' => $data['incurred_on'],
            'recurrence' => $data['recurrence'],
            'recurs_until' => $data['recurs_until'] ?? null,
            'created_by' => $request->user()->getKey(),
        ]);

        AuditLog::record('platform.expense_created', null, ['expense_id' => $expense->getKey(), 'category' => $expense->category, 'amount_cents' => $cents]);

        return back()->with('status', __('finance.expenses.flash.created'));
    }

    /** Estorno: lança o valor de volta no mês atual. A saída original não muda (RF13). */
    public function reverseExpense(Request $request, PlatformExpense $expense): RedirectResponse
    {
        if ($expense->adjusts_expense_id !== null) {
            abort(404);
        }

        $reversal = PlatformExpense::query()->create([
            'category' => $expense->category,
            'description' => __('finance.expenses.reversal_of', ['description' => $expense->description]),
            'amount_cents' => $expense->amount_cents,
            'incurred_on' => CarbonImmutable::now('UTC')->toDateString(),
            'recurrence' => 'once',
            'adjusts_expense_id' => $expense->getKey(),
            'created_by' => $request->user()->getKey(),
        ]);

        AuditLog::record('platform.expense_reversed', null, ['expense_id' => $expense->getKey(), 'reversal_id' => $reversal->getKey()]);

        return back()->with('status', __('finance.expenses.flash.reversed'));
    }

    public function storePayment(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company' => ['required', 'uuid', 'exists:companies,uuid'],
            'amount' => ['required', 'string', 'max:20'],
            'fee' => ['nullable', 'string', 'max:20'],
            'paid_at' => ['required', 'date_format:Y-m-d'],
        ]);

        $company = Company::query()->where('uuid', $data['company'])->firstOrFail();
        $amount = $this->cents($data['amount'], 'amount');
        $fee = isset($data['fee']) && $data['fee'] !== '' ? $this->cents($data['fee'], 'fee') : 0;

        if ($fee > $amount) {
            throw ValidationException::withMessages(['fee' => __('finance.payments.fee_too_high')]);
        }

        $payment = PlatformPayment::query()->create([
            'company_id' => $company->getKey(),
            'amount_cents' => $amount,
            'fee_cents' => $fee,
            'net_cents' => $amount - $fee,
            'paid_at' => CarbonImmutable::parse($data['paid_at'].' 12:00:00', 'UTC'),
            'source' => 'manual',
            'created_by' => $request->user()->getKey(),
        ]);

        AuditLog::record('platform.payment_recorded', null, ['payment_id' => $payment->getKey(), 'amount_cents' => $amount, 'fee_cents' => $fee]);

        return back()->with('status', __('finance.payments.flash.recorded'));
    }

    public function storeTaxRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rate' => ['required', 'string', 'max:10'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ]);

        // "6,00" % vira 600 pontos-base (cents de percentual = bp).
        $rateBp = $this->cents($data['rate'], 'rate');

        if ($rateBp > 10000) {
            throw ValidationException::withMessages(['rate' => __('finance.tax.rate_too_high')]);
        }

        $rule = PlatformTaxRule::query()->create([
            'rate_bp' => $rateBp,
            'effective_from' => $data['effective_from'],
            'created_by' => $request->user()->getKey(),
        ]);

        AuditLog::record('platform.tax_rule_created', null, ['tax_rule_id' => $rule->getKey(), 'rate_bp' => $rateBp]);

        return back()->with('status', __('finance.tax.flash.created'));
    }

    /** Valor digitado em reais (vírgula ou ponto) → centavos inteiros. */
    private function cents(string $value, string $field): int
    {
        $cents = Money::fromDecimal(BrazilianNumber::parseMoney($value));

        if ($cents === null) {
            throw ValidationException::withMessages([$field => __('finance.billing.amount_invalid')]);
        }

        return $cents;
    }

    /** @return list<array<string, mixed>> */
    private function subscriptionRows(): array
    {
        return Subscription::query()->withoutGlobalScope('company')
            ->with('company:id,name,uuid')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (Subscription $s) => [
                'company' => (string) $s->company?->name,
                'plan' => $s->plan,
                'cycle' => $s->billing_cycle,
                'amount_cents' => (int) $s->amount_cents,
                'billing_mode' => $s->billing_mode,
                'source' => $s->source,
                'status' => $s->status,
                'started_at' => $s->created_at?->toDateString(),
                'next_charge' => $s->current_period_end?->toDateString(),
            ])
            ->all();
    }

    /** @return array{active: int, trialing: int, past_due: int} */
    private function liveCounts(): array
    {
        $rows = Subscription::query()->withoutGlobalScope('company')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'active' => (int) ($rows['active'] ?? 0),
            'trialing' => (int) ($rows['trialing'] ?? 0),
            'past_due' => (int) ($rows['past_due'] ?? 0),
        ];
    }

    /** Exporta a tabela de assinaturas em CSV (só admin da plataforma). Valores em centavos; formatação pt-BR fica na tela. */
    private function subscriptionsCsv(CarbonImmutable $now): StreamedResponse
    {
        AuditLog::record('platform.finance_exported', null, ['what' => 'subscriptions']);

        $rows = $this->subscriptionRows();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['empresa', 'plano', 'ciclo', 'valor_centavos', 'cobranca', 'origem', 'situacao', 'inicio', 'proxima_cobranca'], ';');

            foreach ($rows as $row) {
                fputcsv($out, [$row['company'], $row['plan'], $row['cycle'], $row['amount_cents'], $row['billing_mode'], $row['source'], $row['status'], $row['started_at'], $row['next_charge']], ';');
            }

            fclose($out);
        }, 'assinaturas-'.$now->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

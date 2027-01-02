<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CompanyRequest;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\Auth\PasswordManager;
use App\Services\Plans\PlanCancellation;
use App\Services\Plans\PlanManager;
use App\Services\Plans\PlanService;
use App\Services\Platform\CompanyManager;
use App\Services\Platform\CompanyProvisioner;
use App\Support\BrazilianNumber;
use App\Support\Finance\BillingCycle;
use App\Support\Finance\Money;
use App\Support\OneTimeCredential;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Empresas pela plataforma (M6b, 5.4): criar (com o primeiro Admin e senha provisória única), editar nome/razão social,
 * suspender e reativar. Sem excluir (D8) e sem editar o CNPJ (D9). A plataforma não enxerga perfis nem usuários da empresa.
 */
class CompanyController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', Company::class);

        return view('admin.companies.form', ['company' => new Company, 'modules' => app(ModuleActivation::class)->catalog()]);
    }

    public function store(CompanyRequest $request, CompanyProvisioner $provisioner): RedirectResponse
    {
        $this->authorize('create', Company::class);

        $result = $provisioner->provision(
            // Nenhum módulo marcado: a empresa nasce só com o básico e o admin libera depois (ADR-0027).
            ['modules' => $request->validated('modules') ?? []] + $request->validated(),
            CompanyProvisioner::DELIVERY_TEMPORARY_PASSWORD,
            $request->user(),
        );

        OneTimeCredential::flash($request, $result['user']->email, $result['temporaryPassword'], $result['user']->temporary_password_expires_at, route('admin.dashboard'));

        return redirect()->route('admin.companies.credentials');
    }

    public function credentials(Request $request): Response|RedirectResponse
    {
        $this->authorize('viewAny', Company::class);

        $credential = OneTimeCredential::pull($request);

        if ($credential === null) {
            return redirect()->route('admin.dashboard');
        }

        return response()
            ->view('admin.companies.credentials', ['credential' => $credential])
            ->header('Cache-Control', 'no-store, private');
    }

    public function edit(Company $company): View
    {
        $this->authorize('update', $company);

        $plans = app(PlanService::class);
        $current = $plans->resolve($company)['plan'];
        $manual = Subscription::ofCompany($company)->where('source', 'manual')->latest('id')->first();

        return view('admin.companies.form', [
            'company' => $company,
            'admins' => User::query()->where('company_id', $company->getKey())
                ->whereHas('role', fn ($query) => $query->where('is_system_admin', true))
                ->orderBy('name')->get(),
        ]);
    }

    /** Aba "Plano" da empresa (A04a/A06): mesma ação de troca de plano, em tela própria. */
    public function planPage(Company $company): View
    {
        $this->authorize('update', $company);

        $current = app(PlanService::class)->resolve($company)['plan'];
        $manual = Subscription::ofCompany($company)->where('source', 'manual')->latest('id')->first();

        $trial = Subscription::ofCompany($company)->where('status', 'trialing')->latest('id')->first();
        $scheduled = Subscription::ofCompany($company)->where('status', 'scheduled')->latest('id')->first();
        $cancelable = Subscription::ofCompany($company)->where('source', 'manual')->where('status', 'active')->exists()
            && ! Subscription::ofCompany($company)->where('source', 'stripe')->whereIn('status', ['active', 'trialing', 'past_due'])->exists();

        return view('admin.companies.plan', [
            'company' => $company,
            'trialEndsOn' => $trial?->trial_ends_on?->toDateString(),
            'scheduledPlan' => $scheduled?->plan ? config("plans.plans.{$scheduled->plan}.label") : null,
            'planOptions' => collect(PlanManager::ORDER)->mapWithKeys(fn (string $p) => [$p => config("plans.plans.{$p}.label")])->all(),
            'currentPlan' => $current,
            'currentPlanLabel' => config("plans.plans.{$current}.label"),
            'manualEndsOn' => $manual?->current_period_end?->setTimezone($company->timezone())->toDateString(),
            'history' => $this->planHistory($company),
            'cancelable' => $cancelable,
        ]);
    }

    /**
     * Histórico de planos: data e evento de cada troca, e até quando o plano ficou vigente
     * (até a troca seguinte; no último evento, até o vencimento da assinatura).
     *
     * @return Collection<int, array{date: string, event: string, reason: ?string, plan: string, until: string}>
     */
    private function planHistory(Company $company): Collection
    {
        $events = SubscriptionEvent::query()
            ->where('company_id', $company->getKey())
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        // Mesmo filtro por empresa: os ids vêm dos eventos da própria empresa acima.
        $ends = Subscription::withoutGlobalScopes()
            ->whereIn('id', $events->pluck('subscription_id'))
            ->get()
            ->mapWithKeys(fn (Subscription $subscription) => [
                $subscription->getKey() => $subscription->trial_ends_on?->format('Y-m-d')
                    ?? $subscription->current_period_end?->setTimezone($company->timezone())->format('Y-m-d'),
            ]);

        return $events->values()->map(function (SubscriptionEvent $event, int $index) use ($company, $events, $ends) {
            $endDate = $index > 0
                ? $events[$index - 1]->occurred_at->setTimezone($company->timezone())->format('Y-m-d')
                : ($ends[$event->subscription_id] ?? null);

            return [
                'date' => $event->occurred_at->setTimezone($company->timezone())->format(__('app.formats.date')),
                'event' => __('plans.admin.events.'.($event->source === 'platform' && $event->type === 'canceled' ? 'platform_canceled' : $event->type)),
                'reason' => $event->reason,
                'plan' => config("plans.plans.{$event->plan}.label") ?? '',
                'until' => $endDate === null ? '—' : CarbonImmutable::parse($endDate, $company->timezone())->format(__('app.formats.date')),
            ];
        });
    }

    /**
     * REV8-01: a plataforma reemite a senha provisória de um Admin da empresa (mesmo fluxo de exibição única).
     */
    public function reissueAdminPassword(Request $request, Company $company, string $admin, PasswordManager $passwords): RedirectResponse
    {
        $this->authorize('update', $company);

        $user = User::query()
            ->where('company_id', $company->getKey())
            ->where('uuid', $admin)
            ->whereHas('role', fn ($query) => $query->where('is_system_admin', true))
            ->firstOrFail();

        $password = $passwords->resetByAdmin($user, 'platform.admin_password_reissued');

        OneTimeCredential::flash($request, $user->email, $password, $user->temporary_password_expires_at, route('admin.companies.edit', $company));

        return redirect()->route('admin.companies.credentials');
    }

    public function update(CompanyRequest $request, Company $company, CompanyManager $manager): RedirectResponse
    {
        $this->authorize('update', $company);

        $manager->update($company, $request->validated('name'), $request->validated('legal_name'));

        return redirect()->route('admin.dashboard')->with('status', __('admin.companies.flash.updated'));
    }

    /**
     * A04a: sobe o plano de uma empresa manual (sem cobrança). Descer e Stripe são recusados no serviço.
     */
    public function plan(Request $request, Company $company, PlanManager $manager): RedirectResponse
    {
        $this->authorize('update', $company);

        $data = $request->validate([
            'plan' => ['required', Rule::in(PlanManager::ORDER)],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'billing_mode' => ['nullable', Rule::in(['charge', 'exempt'])],
            'billing_cycle' => ['nullable', Rule::in(BillingCycle::CYCLES)],
            'amount' => ['nullable', 'string', 'max:20'],
            'exempt_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $billing = array_filter([
            'billing_mode' => $data['billing_mode'] ?? null,
            'billing_cycle' => $data['billing_cycle'] ?? null,
            'exempt_reason' => $data['exempt_reason'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        if (! empty($data['amount'])) {
            $cents = Money::fromDecimal(BrazilianNumber::parseMoney($data['amount']));

            if ($cents === null) {
                throw ValidationException::withMessages(['amount' => __('finance.billing.amount_invalid')]);
            }

            $billing['amount_cents'] = $cents;
        }

        $manager->raise($company, $data['plan'], isset($data['ends_on']) ? CarbonImmutable::parse($data['ends_on']) : null, $billing);

        return back()->with('status', __('plans.flash.raised'));
    }

    /**
     * Encerra o plano agora, pela plataforma. Motivo obrigatório; a empresa cai para o plano básico na hora.
     */
    public function cancelPlan(Request $request, Company $company, PlanCancellation $cancellation): RedirectResponse
    {
        $this->authorize('update', $company);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $cancellation->cancelByPlatform($company, trim($data['reason']));

        return redirect()->route('admin.companies.plan.edit', $company)->with('status', __('plans.admin.cancel.done'));
    }

    public function status(Request $request, Company $company, CompanyManager $manager): RedirectResponse
    {
        $this->authorize('suspend', $company);

        $status = CompanyStatus::from($request->validate(['status' => ['required', Rule::enum(CompanyStatus::class)]])['status']);

        $manager->setStatus($company, $status);

        return back()->with('status', __($status === CompanyStatus::Suspended ? 'admin.companies.flash.suspended' : 'admin.companies.flash.reactivated'));
    }
}

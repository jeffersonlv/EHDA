<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Plans\PlanManager;
use App\Services\Plans\PlanService;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Área da plataforma: lista de empresas com busca e situação (ações em CompanyController, M6b).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CompanyStatus::class)],
            'plan' => ['nullable', Rule::in(PlanManager::ORDER)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Company::query()
            ->withCount('users')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderBy('name');

        Search::apply($query, ['name', 'legal_name', 'cnpj'], $filters['q'] ?? null);

        // Plano corrente vem do histórico (PlanService). Com filtro de plano, a lista é filtrada pelos ids resolvidos.
        $plans = app(PlanService::class);
        $planOf = [];

        if (($filters['plan'] ?? null) !== null) {
            $planOf = $query->get()->mapWithKeys(fn (Company $company) => [$company->getKey() => $plans->resolve($company)['plan']])->all();
            $query->whereIn('id', array_keys(array_filter($planOf, fn (string $plan) => $plan === $filters['plan'])));
        }

        $companies = $query->paginate(20)->withQueryString();

        $expiries = [];

        foreach ($companies as $company) {
            $planOf[$company->getKey()] ??= $plans->resolve($company)['plan'];
            $expiries[$company->getKey()] = $this->expiryOf($company, $plans);
        }

        return view('admin.dashboard', [
            'companies' => $companies,
            'filters' => array_filter(['q' => $filters['q'] ?? null, 'status' => $filters['status'] ?? null, 'plan' => $filters['plan'] ?? null]),
            'planOf' => $planOf,
            'expiries' => $expiries,
            'planOptions' => collect(PlanManager::ORDER)->mapWithKeys(fn (string $p) => [$p => config("plans.plans.{$p}.label")])->all(),
            'timezone' => (string) config('ehda.default_timezone'),
        ]);
    }

    /**
     * Vencimento do plano com contador de dias: verde com 10 dias ou mais, amarelo de hoje até 9 dias, vermelho depois do vencimento.
     *
     * @return array{date: string, tone: string, label: string}|null
     */
    private function expiryOf(Company $company, PlanService $plans): ?array
    {
        $expiresOn = $plans->expiresOn($company);

        if ($expiresOn === null) {
            return null;
        }

        $days = (int) $company->today()->diffInDays($expiresOn, false);

        $label = match (true) {
            $days === 0 => __('admin.companies.expires_today'),
            $days > 0 => trans_choice('admin.companies.expires_in', $days, ['days' => $days]),
            default => trans_choice('admin.companies.expired_ago', abs($days), ['days' => abs($days)]),
        };

        return [
            'date' => $expiresOn->format(__('app.formats.date')),
            'tone' => match (true) {
                $days >= 10 => 'success',
                $days >= 0 => 'warning',
                default => 'danger',
            },
            'label' => $label,
        ];
    }
}

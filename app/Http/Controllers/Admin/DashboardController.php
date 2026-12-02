<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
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
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Company::query()
            ->withCount('users')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderBy('name');

        Search::apply($query, ['name', 'legal_name', 'cnpj'], $filters['q'] ?? null);

        $companies = $query->paginate(20)->withQueryString();

        return view('admin.dashboard', [
            'companies' => $companies,
            'filters' => array_filter(['q' => $filters['q'] ?? null, 'status' => $filters['status'] ?? null]),
            'timezone' => (string) config('ehda.default_timezone'),
        ]);
    }
}

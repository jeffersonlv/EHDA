<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CompanyRequest;
use App\Models\Company;
use App\Services\Platform\CompanyManager;
use App\Services\Platform\CompanyProvisioner;
use App\Support\OneTimeCredential;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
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

        return view('admin.companies.form', ['company' => new Company]);
    }

    public function store(CompanyRequest $request, CompanyProvisioner $provisioner): RedirectResponse
    {
        $this->authorize('create', Company::class);

        $result = $provisioner->provision($request->validated(), CompanyProvisioner::DELIVERY_TEMPORARY_PASSWORD);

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

        return view('admin.companies.form', ['company' => $company]);
    }

    public function update(CompanyRequest $request, Company $company, CompanyManager $manager): RedirectResponse
    {
        $this->authorize('update', $company);

        $manager->update($company, $request->validated('name'), $request->validated('legal_name'));

        return redirect()->route('admin.dashboard')->with('status', __('admin.companies.flash.updated'));
    }

    public function status(Request $request, Company $company, CompanyManager $manager): RedirectResponse
    {
        $this->authorize('suspend', $company);

        $status = CompanyStatus::from($request->validate(['status' => ['required', Rule::enum(CompanyStatus::class)]])['status']);

        $manager->setStatus($company, $status);

        return back()->with('status', __($status === CompanyStatus::Suspended ? 'admin.companies.flash.suspended' : 'admin.companies.flash.reactivated'));
    }
}

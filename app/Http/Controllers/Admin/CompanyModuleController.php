<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Addons\ModuleActivation;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ativação de módulos adicionais por empresa, feita só pelo admin da plataforma (ADR-0024).
 */
class CompanyModuleController extends Controller
{
    public function update(Request $request, Company $company, string $module, ModuleActivation $activation): RedirectResponse
    {
        $this->authorize('update', $company);
        abort_unless(array_key_exists($module, $activation->catalog()), 404);

        $data = $request->validate(['active' => ['required', 'boolean']]);

        try {
            $activation->set($company, $module, (bool) $data['active'], $request->user());
        } catch (DomainException $exception) {
            return redirect()
                ->route('admin.companies.plan.edit', $company)
                ->withErrors(['active' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.companies.plan.edit', $company)
            ->with('status', $data['active'] ? __('public_notices.admin.activated') : __('public_notices.admin.deactivated'));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\PublicNotices\PublicNoticeActivation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ativação de "Licitações abertas" por empresa, feita só pelo admin da plataforma (ADR-0023, D2).
 */
class CompanyPublicNoticeController extends Controller
{
    public function update(Request $request, Company $company, PublicNoticeActivation $activation): RedirectResponse
    {
        $this->authorize('update', $company);

        $data = $request->validate(['active' => ['required', 'boolean']]);

        $activation->set($company, (bool) $data['active'], $request->user());

        return redirect()
            ->route('admin.companies.plan.edit', $company)
            ->with('status', $data['active'] ? __('public_notices.admin.activated') : __('public_notices.admin.deactivated'));
    }
}

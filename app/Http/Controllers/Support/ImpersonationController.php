<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Acessar como" (ADR-0016). Início e fim só por POST (CSRF). A lógica e a auditoria ficam no serviço.
 */
class ImpersonationController extends Controller
{
    public function start(Request $request, Company $company, User $user, Impersonation $impersonation): RedirectResponse
    {
        $refusal = $impersonation->refusal($request, $request->user(), $user, $company);

        if ($refusal !== null) {
            return back()->with('error', __($refusal));
        }

        $impersonation->start($request, $request->user(), $user);

        return redirect()->route('dashboard');
    }

    public function end(Request $request, Impersonation $impersonation): RedirectResponse
    {
        $state = Impersonation::state($request);

        abort_if($state === null, 404);

        $admin = $impersonation->end($request, 'manual');
        $company = Company::query()->find($state['company_id']);

        if ($admin === null || $company === null) {
            return redirect()->route('login');
        }

        return redirect()->route('admin.companies.edit', $company)->with('status', __('support.flash.ended'));
    }
}

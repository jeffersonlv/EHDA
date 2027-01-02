<?php

namespace App\Http\Controllers\Legal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Legal\AcceptLegalRequest;
use App\Services\Legal\LegalAcceptanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Aceite dos termos pelo próprio usuário de empresa (ADR-0026).
 */
class LegalAcceptanceController extends Controller
{
    public function __construct(private readonly LegalAcceptanceService $acceptances) {}

    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $this->acceptances->isPending($user)) {
            return redirect($user->homeRoute());
        }

        return view('legal.accept', [
            'version' => LegalAcceptanceService::version(),
            'updated' => $this->acceptances->acceptedAnotherVersion($user),
            'companyAdmin' => $user->isCompanyAdmin(),
        ]);
    }

    public function store(AcceptLegalRequest $request): RedirectResponse
    {
        $user = $request->user();

        $this->acceptances->accept($user, $request->ip());

        return redirect()->intended($user->homeRoute())->with('status', __('legal.accept.done'));
    }
}

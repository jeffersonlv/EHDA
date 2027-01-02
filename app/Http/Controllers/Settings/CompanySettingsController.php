<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CompanySettingsRequest;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentStorage;
use App\Services\Plans\PlanCancellation;
use App\Services\Plans\PlanService;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ajustes da PRÓPRIA empresa (M6b, item 6): a rota não aceita empresa, então o Admin da A nunca altera a B.
 */
class CompanySettingsController extends Controller
{
    public function edit(Request $request): View
    {
        $this->authorize('manage-company');

        $company = $request->user()->company;

        $plans = app(PlanService::class);
        $features = $plans->features($company);
        $usedUsers = User::query()->withoutGlobalScopes()->where('company_id', $company->getKey())->where('active', true)->count();
        $usedBytes = app(DocumentStorage::class)->usedBytes($company);

        // Cancelamento só para plano manual ativo (Stripe fica de fora até o A04b).
        $manual = Subscription::ofCompany($company)->where('source', 'manual')->where('status', 'active')->orderByDesc('id')->first();

        return view('settings.company', [
            'company' => $company,
            'zones' => array_values(array_unique([...DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, 'BR'), $company->timezone()])),
            'features' => $features,
            'usedUsers' => $usedUsers,
            'usedBytes' => $usedBytes,
            'canCancelPlan' => $manual !== null,
            'cancelScheduled' => (bool) $manual?->cancel_at_period_end,
        ]);
    }

    /**
     * Cancelamento do plano pelo Admin da própria empresa: "now" encerra na hora; "period_end" não renova.
     */
    public function cancelPlan(Request $request, PlanCancellation $cancellation): RedirectResponse
    {
        $this->authorize('manage-company');

        $data = $request->validate(['mode' => ['required', Rule::in(['now', 'period_end'])]]);
        $company = $request->user()->company;

        if ($data['mode'] === 'now') {
            $cancellation->cancelNow($company);

            return redirect()->route('settings.company.edit')->with('status', __('plans.cancel.now_done'));
        }

        $cancellation->cancelAtPeriodEnd($company);

        return redirect()->route('settings.company.edit')->with('status', __('plans.cancel.period_done'));
    }

    /**
     * Desfaz o cancelamento marcado para o vencimento, enquanto o plano ainda estiver vigente.
     */
    public function undoPlanCancel(PlanCancellation $cancellation): RedirectResponse
    {
        $this->authorize('manage-company');

        $cancellation->undoPeriodEnd(request()->user()->company);

        return redirect()->route('settings.company.edit')->with('status', __('plans.cancel.undone'));
    }

    public function update(CompanySettingsRequest $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('manage-company');

        $company = $request->user()->company;
        $before = ['document_alert_days' => $company->documentAlertDays(), 'timezone' => $company->timezone(), 'input_formatting' => $company->inputFormattingEnabled(), 'default_tax_pct' => $company->defaultTaxPct()];
        $tax = $request->validated('default_tax_pct');
        $after = [
            'document_alert_days' => (int) $request->validated('document_alert_days'),
            'timezone' => $request->validated('timezone'),
            'input_formatting' => $request->boolean('input_formatting'),
            'default_tax_pct' => $tax === null || $tax === '' ? null : number_format((float) $tax, 2, '.', ''),
        ];

        $company->updateSettings($after);

        // Telefone da empresa não entra na auditoria (LGPD).
        $phone = $request->validated('phone');
        $company->phone = $phone === null || trim((string) $phone) === '' ? null : trim((string) $phone);
        $company->phone_is_whatsapp = $company->phone !== null && (bool) $request->validated('phone_is_whatsapp');
        $company->save();

        $audit->log('company.settings_updated', $company, ['before' => $before, 'after' => $after]);

        return back()->with('status', __('settings.company.flash.saved'));
    }
}

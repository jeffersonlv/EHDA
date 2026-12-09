<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CompanySettingsRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentStorage;
use App\Services\Plans\PlanService;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        return view('settings.company', [
            'company' => $company,
            'zones' => array_values(array_unique([...DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, 'BR'), $company->timezone()])),
            'features' => $features,
            'usedUsers' => $usedUsers,
            'usedBytes' => $usedBytes,
        ]);
    }

    public function update(CompanySettingsRequest $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('manage-company');

        $company = $request->user()->company;
        $before = ['document_alert_days' => $company->documentAlertDays(), 'timezone' => $company->timezone()];
        $after = ['document_alert_days' => (int) $request->validated('document_alert_days'), 'timezone' => $request->validated('timezone')];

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

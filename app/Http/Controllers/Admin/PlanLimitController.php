<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlanStorageLimit;
use App\Services\AuditLogger;
use App\Services\Plans\PlanCatalog;
use App\Services\Plans\PlanManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cota de armazenamento de cada plano, definida pelo admin da plataforma (/admin). Vale para todas as empresas do plano.
 * Sem empresa na rota: a cota é global. Planos sem envio ficam em 0 MB (validado no servidor).
 */
class PlanLimitController extends Controller
{
    public function index(PlanCatalog $catalog): View
    {
        $plans = $catalog->plans();

        return view('admin.plans.index', [
            'plans' => collect(PlanManager::ORDER)->map(fn (string $key) => [
                'key' => $key,
                'label' => $plans[$key]['label'],
                'upload' => (bool) $plans[$key]['upload'],
                'storage_mb' => (int) $plans[$key]['storage_mb'],
            ])->all(),
        ]);
    }

    public function update(Request $request, string $plan, PlanCatalog $catalog, AuditLogger $audit): RedirectResponse
    {
        $definition = config("plans.plans.{$plan}");
        $rules = $definition['upload']
            ? ['required', 'integer', 'min:0', 'max:'.PlanCatalog::MAX_STORAGE_MB]
            : ['required', 'integer', 'in:0'];

        $validated = $request->validateWithBag('plan_'.$plan, ['storage_mb' => $rules]);

        $before = $catalog->storageMb($plan);
        $after = (int) $validated['storage_mb'];

        PlanStorageLimit::query()->updateOrCreate(['plan' => $plan], ['storage_mb' => $after]);

        $audit->log('plans.storage_limit_updated', null, [
            'plan' => $plan,
            'before_mb' => $before,
            'after_mb' => $after,
        ]);

        return redirect()->route('admin.plans.index')->with('status', __('plans.limits.saved', ['plan' => $definition['label']]));
    }
}

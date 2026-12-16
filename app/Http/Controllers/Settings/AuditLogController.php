<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditLabels;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Aba "Logs" de Configurações (OWASP A09): o que aconteceu na empresa, quem fez e quando.
 * Só o Admin da empresa chega aqui (rota com can:manage-company). A consulta é sempre da empresa de
 * quem age; nenhum company_id vem do request, e usuário/ação do filtro são validados contra a própria empresa.
 */
class AuditLogController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $user = $request->user();
        $companyId = $user->company_id;
        $timezone = $user->company->timezone();

        $filters = $request->validate([
            'user' => ['nullable', 'uuid', Rule::exists('users', 'uuid')->where('company_id', $companyId)],
            'action' => ['nullable', 'string', 'max:80', Rule::in($this->actions($companyId))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = AuditLog::query()
            ->where('company_id', $companyId)
            ->with('user:id,uuid,name')
            ->latest('created_at')
            ->latest('id');

        if (($filters['user'] ?? null) !== null) {
            $query->whereHas('user', fn ($q) => $q->where('uuid', $filters['user']));
        }

        if (($filters['action'] ?? null) !== null) {
            $query->where('action', $filters['action']);
        }

        if (($filters['from'] ?? null) !== null) {
            $query->where('created_at', '>=', CarbonImmutable::createFromFormat('Y-m-d', $filters['from'], $timezone)->startOfDay()->utc());
        }

        if (($filters['to'] ?? null) !== null) {
            $query->where('created_at', '<=', CarbonImmutable::createFromFormat('Y-m-d', $filters['to'], $timezone)->endOfDay()->utc());
        }

        $logs = $query->paginate(self::PER_PAGE)->withQueryString();

        return view('settings.logs.index', [
            'logs' => $logs,
            'subjectNames' => AuditLabels::resolveSubjects($logs->getCollection(), $companyId),
            'filters' => array_filter($filters, fn ($value) => $value !== null),
            'users' => User::query()->where('company_id', $companyId)->orderBy('name')->get(['uuid', 'name']),
            'actions' => collect($this->actions($companyId))->mapWithKeys(fn (string $action) => [$action => AuditLabels::action($action)])->sort(),
            'timezone' => $timezone,
        ]);
    }

    /**
     * Ações já registradas na empresa (para o filtro); limitado para não crescer sem controle.
     *
     * @return list<string>
     */
    private function actions(int $companyId): array
    {
        return AuditLog::query()
            ->where('company_id', $companyId)
            ->distinct()
            ->orderBy('action')
            ->limit(500)
            ->pluck('action')
            ->all();
    }
}

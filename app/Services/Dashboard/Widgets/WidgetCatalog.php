<?php

namespace App\Services\Dashboard\Widgets;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\User;
use App\Services\Permissions\PermissionResolver;

/**
 * Catálogo fechado de widgets do dashboard (ADR-0031). Só entra aqui o que tem fonte real de dados.
 *
 * "module" é a permissão de origem: sem "Ver" nesse módulo o widget não aparece na biblioteca nem responde dados.
 * Widget sem módulo (null) é o alerta do sistema, que já filtra cada alerta pelas permissões.
 */
class WidgetCatalog
{
    /** Largura em colunas de 12 (lg); no tablet o widget ocupa meia linha ou a linha toda. */
    public const WIDTHS = [4, 6, 12];

    public const DEFAULT_WIDTH = 6;

    /**
     * @var array<string, array{title: string, module: ?Module, kind: string, periodable: bool, exportable: bool}>
     */
    private const DEFINITIONS = [
        'tenders_pending' => ['title' => 'Editais pendentes', 'module' => Module::Tenders, 'kind' => 'kpis', 'periodable' => false, 'exportable' => true],
        'tenders_sessions_week' => ['title' => 'Sessões nos próximos 7 dias', 'module' => Module::Tenders, 'kind' => 'kpis', 'periodable' => false, 'exportable' => true],
        'tenders_by_status' => ['title' => 'Editais por status', 'module' => Module::Tenders, 'kind' => 'list', 'periodable' => true, 'exportable' => true],
        'quotes_awaiting' => ['title' => 'Orçamentos aguardando resposta', 'module' => Module::Quotes, 'kind' => 'kpis', 'periodable' => false, 'exportable' => true],
        'post_sale_commitments' => ['title' => 'Empenhos no período', 'module' => Module::PostSale, 'kind' => 'kpis', 'periodable' => true, 'exportable' => true],
        'activities_summary' => ['title' => 'Atividades do Kanban', 'module' => Module::Kanban, 'kind' => 'kpis', 'periodable' => true, 'exportable' => true],
        'activities_overdue' => ['title' => 'Atividades atrasadas', 'module' => Module::Kanban, 'kind' => 'list', 'periodable' => false, 'exportable' => true],
        'activities_recent' => ['title' => 'Atividades concluídas recentemente', 'module' => Module::Kanban, 'kind' => 'list', 'periodable' => true, 'exportable' => true],
        'team_ranking' => ['title' => 'Atividades concluídas por pessoa', 'module' => Module::Kanban, 'kind' => 'list', 'periodable' => true, 'exportable' => true],
        'alerts' => ['title' => 'O que precisa da sua atenção', 'module' => null, 'kind' => 'alerts', 'periodable' => false, 'exportable' => false],
    ];

    /**
     * Modelos prontos de layout, por finalidade (ADR-0031, fase 2). Ordem = ordem no painel.
     *
     * @var array<string, array{title: string, widgets: list<string>}>
     */
    public const TEMPLATES = [
        'executivo' => ['title' => 'Executivo', 'widgets' => ['alerts', 'tenders_sessions_week', 'tenders_pending', 'post_sale_commitments', 'activities_summary']],
        'operacional' => ['title' => 'Operacional', 'widgets' => ['alerts', 'activities_overdue', 'activities_recent', 'tenders_by_status', 'quotes_awaiting', 'tenders_sessions_week']],
        'financeiro' => ['title' => 'Financeiro', 'widgets' => ['post_sale_commitments', 'tenders_by_status', 'alerts']],
        'produtividade' => ['title' => 'Produtividade', 'widgets' => ['activities_summary', 'team_ranking', 'activities_recent']],
        'equipe' => ['title' => 'Gestão de equipe', 'widgets' => ['team_ranking', 'activities_summary', 'activities_overdue']],
    ];

    public function __construct(private readonly PermissionResolver $permissions) {}

    public function exists(string $key): bool
    {
        return array_key_exists($key, self::DEFINITIONS);
    }

    /**
     * @return array{title: string, module: ?Module, kind: string, periodable: bool, exportable: bool}|null
     */
    public function definition(string $key): ?array
    {
        return self::DEFINITIONS[$key] ?? null;
    }

    public function title(string $key): string
    {
        return self::DEFINITIONS[$key]['title'] ?? $key;
    }

    /**
     * Widget que o usuário pode ver (tem "Ver" na origem).
     */
    public function allowed(User $user, string $key): bool
    {
        $definition = $this->definition($key);

        if ($definition === null) {
            return false;
        }

        return $definition['module'] === null || $this->permissions->allows($user, $definition['module'], PermissionAction::View);
    }

    /**
     * @return list<string> chaves do catálogo que o usuário pode adicionar
     */
    public function keysFor(User $user): array
    {
        return array_values(array_filter(array_keys(self::DEFINITIONS), fn (string $key) => $this->allowed($user, $key)));
    }

    /**
     * Layout inicial por perfil (ADR-0031, 13.2): administrador vê o executivo; os demais, o operacional.
     *
     * @return list<string>
     */
    public function defaultWidgets(User $user): array
    {
        $template = $user->isCompanyAdmin() ? 'executivo' : 'operacional';

        return $this->allowedOnly($user, self::TEMPLATES[$template]['widgets']);
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function allowedOnly(User $user, array $keys): array
    {
        return array_values(array_filter($keys, fn (string $key) => $this->allowed($user, $key)));
    }
}

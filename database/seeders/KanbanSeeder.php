<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\CompanyModuleActivation;
use App\Models\KanbanBoard;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Kanban\BoardService;
use App\Services\Kanban\CardService;

/**
 * Kanban de demonstração (ADR-0030): liga o módulo e cria um quadro em cada empresa. Idempotente por empresa.
 */
class KanbanSeeder
{
    public function __construct(
        private readonly BoardService $boards,
        private readonly CardService $cards,
    ) {}

    public function run(Company $a, Company $b, User $userA, User $userB, User $platformAdmin): void
    {
        AuditLogger::withoutModelEvents(function () use ($a, $b, $userA, $userB, $platformAdmin) {
            $this->company($a, $userA, $platformAdmin, 'Entregas do mês', [
                [0, 'Separar certidões do PE 045/2026', 'high', 3],
                [0, 'Cobrar orçamento do detergente', 'none', null],
                [0, 'Conferir amostras da luva nitrílica', 'medium', -2],
                [1, 'Enviar proposta assinada', 'urgent', 1],
                [2, 'Atualizar contato do órgão', 'low', null],
            ]);
            $this->company($b, $userB, $platformAdmin, 'Tarefas da equipe', [[0, 'Revisar preços da tabela', 'none', 5]]);
        });
    }

    /**
     * @param  list<array{0: int, 1: string, 2: string, 3: ?int}>  $cards  coluna, título, prioridade e prazo em dias
     */
    private function company(Company $company, User $user, User $platformAdmin, string $name, array $cards): void
    {
        if (KanbanBoard::query()->forCompany($company)->exists()) {
            return;
        }

        $this->activate($company, $platformAdmin);
        $board = $this->boards->create(['name' => $name], [], $user);
        $columns = $board->columns()->forCompany($company)->get();

        foreach ($cards as [$column, $title, $priority, $days]) {
            $this->cards->create($board, $columns[$column], [
                'title' => $title,
                'priority' => $priority,
                'due_date' => $days === null ? null : $company->today()->addDays($days)->toDateString(),
            ], $user);
        }
    }

    /**
     * Direto na tabela: ModuleActivation audita, e o seed não é ação de usuário.
     */
    private function activate(Company $company, User $platformAdmin): void
    {
        $row = CompanyModuleActivation::query()->forCompany($company)->where('module', 'kanban')->first() ?? new CompanyModuleActivation;
        $row->forceFill([
            'company_id' => $company->getKey(),
            'module' => 'kanban',
            'active' => true,
            'changed_at' => now(),
            'changed_by' => $platformAdmin->getKey(),
        ])->save();
    }
}

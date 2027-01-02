<?php

namespace App\Services\Dashboard\Widgets;

use App\Enums\QuoteStatus;
use App\Enums\TenderStatus;
use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\Quote;
use App\Models\Tender;
use App\Models\User;
use App\Services\Dashboard\DashboardData;
use App\Support\CompanyClock;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Dados reais de cada widget do catálogo (ADR-0031). Toda consulta passa pelo escopo da empresa e pelos quadros
 * que o usuário enxerga (KanbanBoard::visibleTo), e nenhum valor de compra ou margem é lido aqui.
 *
 * Formato devolvido: ['kind' => kpis|list|alerts, 'items' => [...], 'note' => string|null].
 * Em kpis, cada item tem label, value e hint; em list, title, meta e value; em alerts, os alertas do DashboardData.
 */
class WidgetData
{
    /** Quantos itens as listas mostram. */
    public const LIST_LIMIT = 5;

    public function __construct(private readonly WidgetCatalog $catalog, private readonly DashboardData $dashboard) {}

    /**
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    public function for(User $user, string $key, DashboardPeriod $period): array
    {
        $company = $user->company;
        $today = $company->today();

        return match ($key) {
            'tenders_pending' => $this->tendersPending(),
            'tenders_sessions_week' => $this->tendersSessionsWeek($user, $today),
            'tenders_by_status' => $this->tendersByStatus($user, $period),
            'quotes_awaiting' => $this->quotesAwaiting($today),
            'post_sale_commitments' => $this->postSaleCommitments($user, $period),
            'activities_summary' => $this->activitiesSummary($user, $period, $today),
            'activities_overdue' => $this->activitiesOverdue($user, $today),
            'activities_recent' => $this->activitiesRecent($user, $period),
            'team_ranking' => $this->teamRanking($user, $period),
            'alerts' => $this->alerts($user),
            default => ['kind' => 'list', 'items' => [], 'note' => null],
        };
    }

    /**
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function tendersPending(): array
    {
        $count = Tender::query()->where('status', TenderStatus::Pending->value)->count();

        return $this->kpis([['label' => 'Pendentes de resultado', 'value' => $count, 'hint' => 'Sessão já passou e falta informar o resultado.', 'url' => route('tenders.index', ['status' => TenderStatus::Pending->value])]]);
    }

    private function tendersSessionsWeek(User $user, CarbonImmutable $today): array
    {
        $from = CompanyClock::startOfDayUtc($today, $user->company);
        $to = CompanyClock::endOfDayUtc($today->addDays(DashboardData::SESSION_DAYS), $user->company);

        $count = Tender::query()
            ->where('status', TenderStatus::Scheduled->value)
            ->whereBetween('session_at', [$from, $to])
            ->count();

        return $this->kpis([['label' => 'Sessões agendadas', 'value' => $count, 'hint' => 'Hoje até o fim do dia '.DashboardData::SESSION_DAYS.' dias à frente.', 'url' => route('tenders.index')]]);
    }

    /**
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function tendersByStatus(User $user, DashboardPeriod $period): array
    {
        [$from, $to] = $period->instants($user->company);

        $counts = Tender::query()
            ->whereBetween('session_at', [$from, $to])
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $items = [];

        foreach (TenderStatus::cases() as $status) {
            $items[] = ['title' => $status->label(), 'meta' => 'Editais com sessão no período', 'value' => (int) ($counts[$status->value] ?? 0), 'url' => route('tenders.index', ['status' => $status->value])];
        }

        return $this->rows($items, 'Conta editais pela data da sessão dentro do período.');
    }

    /**
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function quotesAwaiting(CarbonImmutable $today): array
    {
        $awaiting = Quote::query()->where('status', QuoteStatus::Awaiting->value);
        $stale = (clone $awaiting)->where('requested_at', '<', $today->subDays(DashboardData::QUOTE_STALE_DAYS)->startOfDay());

        return $this->kpis([
            ['label' => 'Aguardando resposta', 'value' => (clone $awaiting)->count(), 'hint' => 'Orçamentos solicitados e ainda sem preço.', 'url' => route('quotes.index')],
            ['label' => 'Há mais de '.DashboardData::QUOTE_STALE_DAYS.' dias', 'value' => $stale->count(), 'hint' => 'Vale cobrar o fornecedor.', 'url' => route('quotes.index')],
        ]);
    }

    /**
     * Valor de venda (empenho e nota), como o painel de faturamento (ADR-0022). Nenhum valor de compra.
     *
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function postSaleCommitments(User $user, DashboardPeriod $period): array
    {
        [$from, $to] = $period->dates();

        $notes = CommitmentNote::query()->whereBetween('issued_at', [$from, $to]);
        $total = (clone $notes)->sum('amount');
        $invoiced = Invoice::query()->whereBetween('issued_at', [$from, $to])->sum('amount');

        return $this->kpis([
            ['label' => 'Empenhado', 'value' => Money::format(Money::toCents((string) $total)), 'hint' => 'Soma dos empenhos emitidos no período.', 'url' => route('tenders.index')],
            ['label' => 'Notas fiscais', 'value' => Money::format(Money::toCents((string) $invoiced)), 'hint' => 'Soma das notas emitidas no período.', 'url' => route('tenders.index')],
            ['label' => 'Empenhos emitidos', 'value' => (clone $notes)->count(), 'hint' => null, 'url' => route('tenders.index')],
        ]);
    }

    /**
     * Cartões com prazo no período: total, concluídos e pendentes; a porcentagem é dos concluídos. Atrasadas são
     * sempre as de hoje para trás, sem o filtro de período.
     *
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function activitiesSummary(User $user, DashboardPeriod $period, CarbonImmutable $today): array
    {
        $visible = $this->visibleBoards($user);
        [$from, $to] = $period->dates();

        $due = KanbanCard::query()->whereIn('kanban_board_id', $visible)->whereBetween('due_date', [$from, $to]);
        $total = (clone $due)->count();
        $done = (clone $due)->whereNotNull('done_at')->count();
        $overdue = KanbanCard::query()->whereIn('kanban_board_id', $visible)
            ->whereNull('done_at')->whereDate('due_date', '<', $today->format('Y-m-d'))->count();
        $percent = $total > 0 ? (int) round($done / $total * 100).'%' : '—';

        return $this->kpis([
            ['label' => 'Com prazo no período', 'value' => $total, 'hint' => 'Cartões com data de entrega no período.', 'url' => route('kanban.index')],
            ['label' => 'Concluídas', 'value' => $done, 'hint' => null, 'url' => route('kanban.index')],
            ['label' => 'Pendentes', 'value' => $total - $done, 'hint' => null, 'url' => route('kanban.index')],
            ['label' => 'Atrasadas', 'value' => $overdue, 'hint' => 'Sem conclusão e com prazo vencido, sem filtro de período.', 'url' => route('kanban.index')],
            ['label' => '% de conclusão', 'value' => $percent, 'hint' => 'Concluídas sobre o total com prazo no período.', 'url' => null],
        ]);
    }

    /**
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function activitiesOverdue(User $user, CarbonImmutable $today): array
    {
        $cards = KanbanCard::query()
            ->with('board:id,uuid,name')
            ->whereIn('kanban_board_id', $this->visibleBoards($user))
            ->whereNull('done_at')
            ->whereDate('due_date', '<', $today->format('Y-m-d'))
            ->orderBy('due_date')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'uuid', 'title', 'due_date', 'kanban_board_id']);

        return $this->rows(
            $cards->map(fn (KanbanCard $card) => [
                'title' => $card->title,
                'meta' => $card->board->name.' · venceu em '.$card->due_date->format('d/m/Y'),
                'value' => null,
                'url' => route('kanban.show', $card->board),
            ])->all(),
            null,
            'Nenhuma atividade atrasada. Bom sinal.',
        );
    }

    /**
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function activitiesRecent(User $user, DashboardPeriod $period): array
    {
        [$from, $to] = $period->instants($user->company);

        $cards = KanbanCard::query()
            ->with('board:id,uuid,name')
            ->whereIn('kanban_board_id', $this->visibleBoards($user))
            ->whereBetween('done_at', [$from, $to])
            ->orderByDesc('done_at')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'uuid', 'title', 'done_at', 'kanban_board_id']);

        return $this->rows(
            $cards->map(fn (KanbanCard $card) => [
                'title' => $card->title,
                'meta' => $card->board->name.' · concluída em '.CompanyClock::toLocal($card->done_at, $user->company)->format('d/m/Y'),
                'value' => null,
                'url' => route('kanban.show', $card->board),
            ])->all(),
            null,
            'Nenhuma atividade concluída no período.',
        );
    }

    /**
     * Administrador vê todas as pessoas da empresa; os demais só veem a própria linha. Não há hierarquia de equipe
     * no sistema ainda, então "gestor" não recebe a equipe inteira.
     *
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function teamRanking(User $user, DashboardPeriod $period): array
    {
        [$from, $to] = $period->instants($user->company);

        $query = DB::table('kanban_card_assignees as a')
            ->join('kanban_cards as c', 'c.id', '=', 'a.kanban_card_id')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('c.company_id', $user->company_id)
            ->whereIn('c.kanban_board_id', $this->visibleBoards($user))
            ->whereNotNull('c.done_at')
            ->whereBetween('c.done_at', [$from, $to])
            ->groupBy('u.id', 'u.name')
            ->orderByDesc('total')
            ->orderBy('u.name')
            ->limit(10)
            ->selectRaw('u.name as name, count(*) as total');

        if (! $user->isCompanyAdmin()) {
            $query->where('a.user_id', $user->getKey());
        }

        $rows = $query->get();

        return $this->rows(
            $rows->map(fn ($row) => ['title' => $row->name, 'meta' => 'Cartões concluídos no período', 'value' => (int) $row->total, 'url' => null])->all(),
            $user->isCompanyAdmin() ? null : 'Você vê só a sua linha. A equipe aparece para quem administra a empresa.',
            'Nenhuma atividade concluída no período.',
        );
    }

    /**
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function alerts(User $user): array
    {
        return ['kind' => 'alerts', 'items' => $this->dashboard->for($user)['alerts'], 'note' => null];
    }

    /**
     * Ids dos quadros que o usuário enxerga (quadros privados só para quem é membro ou administra).
     */
    private function visibleBoards(User $user): Builder
    {
        return KanbanBoard::query()->visibleTo($user)->select('id');
    }

    /**
     * @param  list<array{label: string, value: mixed, hint: ?string, url: ?string}>  $items
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function kpis(array $items): array
    {
        return ['kind' => 'kpis', 'items' => $items, 'note' => null];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    private function rows(array $items, ?string $note, ?string $empty = null): array
    {
        return ['kind' => 'list', 'items' => $items, 'note' => $note, 'empty' => $empty];
    }
}

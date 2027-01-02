<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Enums\TenderStatus;
use App\Http\Requests\Lists\TenderIndexRequest;
use App\Http\Requests\Tenders\TenderRequest;
use App\Models\Company;
use App\Models\KanbanCard;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Segment;
use App\Models\Tender;
use App\Services\Addons\ModuleActivation;
use App\Services\AuditLogger;
use App\Services\Permissions\PermissionResolver;
use App\Services\PublicNotices\PublicNoticeImport;
use App\Services\Tenders\TenderDocumentAlerts;
use App\Services\Tenders\TenderService;
use App\Support\CompanyClock;
use App\Support\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Editais (M2): lista/fila de pendentes, cadastro com itens, detalhe e exportação.
 * Regras no TenderService/TenderStatusUpdater; aqui só autoriza, valida e redireciona.
 *
 * Regra do M1 (SEC1-01): dado de outro módulo depende do "Ver" daquele módulo — sem Ver em
 * Órgãos não aparece o nome do órgão (lista, detalhe, CSV, filtro, busca, formulário);
 * sem Ver em Produtos não aparecem os produtos dos itens.
 */
class TenderController extends Controller
{
    /** Situações do quadro: chave = aba da lista; "won" junta vencido total e parcial. */
    private const BOARD_COLUMNS = [
        'scheduled' => ['scheduled'],
        'pending' => ['pending'],
        'won' => ['won', 'partially_won'],
        'lost' => ['lost'],
    ];

    private const BOARD_LIMIT = 20;

    public function index(TenderIndexRequest $request): View
    {
        $this->authorize('viewAny', Tender::class);

        $company = $this->company();
        $filters = $request->filters();
        $canSeePublicBodies = $request->canSeePublicBodies();
        $counts = Tender::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n);
        $board = $request->isBoard();
        $base = $this->query($filters, $company, $canSeePublicBodies);

        if ($request->filled('view')) {
            Cookie::queue(Tender::VIEW_COOKIE, $board ? 'board' : 'list', 60 * 24 * 365);
        }

        return view('tenders.index', [
            'tenders' => $board ? null : (clone $base)->with($canSeePublicBodies ? ['publicBody'] : [])->withResultCounts()->paginate(20)->withQueryString(),
            'board' => $board,
            'columns' => $board ? $this->boardColumns($base, $canSeePublicBodies) : [],
            'boardLimit' => self::BOARD_LIMIT,
            'filters' => $filters,
            'company' => $company,
            'counts' => [
                'all' => $counts->sum(),
                'pending' => $counts->get(TenderStatus::Pending->value, 0),
                'scheduled' => $counts->get(TenderStatus::Scheduled->value, 0),
                'won' => $counts->get(TenderStatus::Won->value, 0) + $counts->get(TenderStatus::PartiallyWon->value, 0),
                'lost' => $counts->get(TenderStatus::Lost->value, 0),
                'challenged' => Tender::query()->challenged()->count(),
            ],
            'canSeePublicBodies' => $canSeePublicBodies,
            'publicBodies' => $canSeePublicBodies ? PublicBody::query()->orderBy('name')->get(['id', 'uuid', 'name']) : collect(),
        ]);
    }

    /**
     * Colunas do quadro: uma por situação da lista (as mesmas abas). Só as N primeiras de cada coluna,
     * na ordem da fila; o total vem de uma única contagem sobre o mesmo filtro.
     *
     * @return list<array{key: string, total: int, tenders: Collection<int, Tender>}>
     */
    private function boardColumns(Builder $base, bool $withPublicBodies): array
    {
        $totals = (clone $base)->reorder()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n);

        return collect(self::BOARD_COLUMNS)->map(fn (array $statuses, string $key) => [
            'key' => $key,
            'total' => collect($statuses)->sum(fn (string $status) => $totals->get($status, 0)),
            'tenders' => (clone $base)
                ->whereIn('status', $statuses)
                ->with($withPublicBodies ? ['publicBody'] : [])
                ->withResultCounts()
                ->queueOrder()
                ->limit(self::BOARD_LIMIT)
                ->get(),
        ])->values()->all();
    }

    public function export(TenderIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', Tender::class);

        $company = $this->company();
        $filters = $request->filters();
        $canSeePublicBodies = $request->canSeePublicBodies();
        $query = $this->query($filters, $company, $canSeePublicBodies);

        $audit->log('tenders.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count()]);

        $query->with([...($canSeePublicBodies ? ['publicBody'] : []), 'creator:id,name', 'documents:id,tender_id,valid_until', 'generalDocuments:id,valid_until'])->withResultCounts();
        $timezone = $company->timezone();
        $columns = ['number', 'uasg', 'public_body', 'object', 'portal', 'session', 'timezone', 'status', 'items', 'informed', 'won', 'documents', 'documents_alert', 'created_by', 'created_at'];

        if (! $canSeePublicBodies) {
            $columns = array_values(array_diff($columns, ['public_body']));
        }

        return CsvExporter::download(
            'editais-'.now($timezone)->format('Y-m-d').'.csv',
            array_map(fn (string $f) => __('tenders.export.'.$f), $columns),
            $query,
            fn (Tender $t) => array_values(array_filter([
                $t->number,
                $t->uasg,
                $canSeePublicBodies ? $t->publicBody->name : false,
                $t->object,
                $t->portal,
                $t->localSessionAt($company)->format(__('app.formats.datetime')),
                $timezone,
                $t->statusLabel(),
                $t->items_count,
                $t->informed_items_count,
                $t->won_items_count,
                $t->documents->count() + $t->generalDocuments->count(),
                TenderDocumentAlerts::for($t, $company)->count(),
                $t->creator?->name,
                CompanyClock::toLocal($t->created_at, $company)->format(__('app.formats.datetime')),
            ], fn ($value) => $value !== false)),
        );
    }

    public function create(Request $request, PublicNoticeImport $import): View|RedirectResponse
    {
        $this->authorize('create', Tender::class);

        if ($request->filled('from_pncp')) {
            $prefill = $import->prefill($request->user(), (string) $request->query('from_pncp'));

            if ($prefill['existing'] !== null) {
                return redirect()->route('tenders.show', $prefill['existing']);
            }

            // Passo 1: escolher os itens do PNCP. Nenhum vem marcado por padrão.
            if (! $request->has('items')) {
                return view('public-notices.import-items', [
                    'notice' => $prefill['notice'],
                    'tz' => $this->company()->timezone(),
                ]);
            }

            return $this->form(
                $prefill['tender'],
                $prefill['control'],
                $import->rowsFor($prefill['notice'], (array) $request->input('items', []), $this->visibility()['products']),
            );
        }

        $tender = new Tender;
        $tender->setRelation('items', collect());

        return $this->form($tender);
    }

    public function store(TenderRequest $request, TenderService $service): RedirectResponse
    {
        $this->authorize('create', Tender::class);

        $tender = $service->save(new Tender, $request->tenderData(), $request->user());

        return redirect()->route('tenders.show', $tender)->with('status', __($tender->status === TenderStatus::Pending ? 'tenders.flash.created_pending' : 'tenders.flash.created'));
    }

    public function show(Tender $tender): View
    {
        $this->authorize('view', $tender);

        $company = $this->company();
        $see = $this->visibility();
        $tender->load([
            ...($see['publicBodies'] ? ['publicBody'] : []),
            ...($see['products'] ? ['items.product'] : ['items']),
            'creator:id,name', 'documents', 'generalDocuments',
        ]);

        // M4: "Simular" e a contagem de simulações salvas por item (sem N+1), só com Ver em Calculadora; nunca margem.
        $canSimulate = app(PermissionResolver::class)->allows(request()->user(), Module::Calculator);
        $simulations = $canSimulate ? $tender->items()->withCount('priceSimulations')->pluck('price_simulations_count', 'uuid') : collect();

        return view('tenders.show', [
            'tender' => $tender,
            'company' => $company,
            'canSeePublicBodies' => $see['publicBodies'],
            'canSeeProducts' => $see['products'],
            'canSimulate' => $canSimulate,
            'simulations' => $simulations,
            'alerts' => TenderDocumentAlerts::for($tender, $company),
            'informed' => $tender->items->filter->isLocked()->count(),
            'kanbanCards' => $this->kanbanCardsFor($tender),
        ]);
    }

    public function edit(Tender $tender): View
    {
        $this->authorize('update', $tender);

        $tender->load([$this->visibility()['products'] ? 'items.product' : 'items']);

        return $this->form($tender);
    }

    public function update(TenderRequest $request, Tender $tender, TenderService $service): RedirectResponse
    {
        $this->authorize('update', $tender);

        $service->save($tender, $request->tenderData(), $request->user());

        return redirect()->route('tenders.show', $tender)->with('status', __('tenders.flash.updated'));
    }

    public function destroy(Tender $tender, TenderService $service): RedirectResponse
    {
        $this->authorize('delete', $tender);

        $service->delete($tender);

        return redirect()->route('tenders.index')->with('status', __('tenders.flash.deleted', ['number' => $tender->number]));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters, Company $company, bool $withPublicBodies): Builder
    {
        return Tender::query()->filter($filters, $company, null, $withPublicBodies)->queueOrder();
    }

    /**
     * "Ver" nos módulos cujos dados aparecem no edital (regra do M1, SEC1-01).
     *
     * @return array{publicBodies: bool, products: bool}
     */
    /**
     * Cartões do Kanban ligados a este edital, só dos quadros que o usuário enxerga (ADR-0030).
     *
     * @return Collection<int, KanbanCard>
     */
    private function kanbanCardsFor(Tender $tender): Collection
    {
        $user = request()->user();

        if (! app(ModuleActivation::class)->isActive($this->company(), 'kanban')
            || ! app(PermissionResolver::class)->allows($user, Module::Kanban)) {
            return collect();
        }

        return KanbanCard::query()
            ->where('tender_id', $tender->getKey())
            ->whereNull('archived_at')
            ->whereHas('board', fn (Builder $b) => $b->visibleTo($user))
            ->with(['board:id,uuid,name', 'column:id,name'])
            ->orderBy('title')
            ->get();
    }

    private function visibility(): array
    {
        $resolver = app(PermissionResolver::class);
        $user = request()->user();

        return [
            'publicBodies' => $resolver->allows($user, Module::PublicBodies),
            'products' => $resolver->allows($user, Module::Products),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $prefillItems  linhas vindas do PNCP (só na importação)
     */
    private function form(Tender $tender, ?string $pncpControlNumber = null, array $prefillItems = []): View
    {
        $company = $this->company();
        $resolver = app(PermissionResolver::class);
        $user = request()->user();
        $see = $this->visibility();

        if ($see['publicBodies'] && $tender->exists) {
            $tender->loadMissing('publicBody');
        }

        // Órgão do PNCP: se já existe na empresa, é selecionado; se não, o aviso diz que será cadastrado ao salvar.
        $import = app(PublicNoticeImport::class);
        $suggestedBody = $see['publicBodies'] && $pncpControlNumber !== null ? $import->findPublicBodyFor($pncpControlNumber) : null;
        $pncpBody = $see['publicBodies'] && $pncpControlNumber !== null ? $import->pncpBodyDetails($pncpControlNumber) : null;

        return view('tenders.form', [
            'tender' => $tender,
            'company' => $company,
            'canSeePublicBodies' => $see['publicBodies'],
            'canSeeProducts' => $see['products'],
            'publicBodies' => $see['publicBodies'] ? PublicBody::query()->orderBy('name')->get(['id', 'uuid', 'name']) : collect(),
            'products' => $see['products'] ? Product::query()->with('segment:id,name')->orderBy('name')->get(['id', 'uuid', 'name', 'unit', 'type', 'segment_id']) : collect(),
            'segments' => $see['products'] && $resolver->allows($user, Module::Products, 'create') ? Segment::query()->orderBy('name')->get(['id', 'uuid', 'name']) : collect(),
            'canCreatePublicBody' => $resolver->allows($user, Module::PublicBodies, 'create'),
            'canCreateProduct' => $resolver->allows($user, Module::Products, 'create'),
            'nowLocal' => now($company->timezone())->format('Y-m-d\TH:i'),
            'pncpControlNumber' => $pncpControlNumber,
            'prefillItems' => $prefillItems,
            'suggestedPublicBody' => $suggestedBody?->uuid,
            'pncpBody' => $pncpBody,
        ]);
    }

    private function company(): Company
    {
        return request()->user()->company;
    }
}

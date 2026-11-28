<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Enums\TenderStatus;
use App\Http\Requests\Lists\TenderIndexRequest;
use App\Http\Requests\Tenders\TenderRequest;
use App\Models\Company;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Services\AuditLogger;
use App\Services\Permissions\PermissionResolver;
use App\Services\Tenders\TenderDocumentAlerts;
use App\Services\Tenders\TenderService;
use App\Support\CompanyClock;
use App\Support\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Editais (M2): lista/fila de pendentes, cadastro com itens, detalhe e exportação.
 * Regras no TenderService/TenderStatusUpdater; aqui só autoriza, valida e redireciona.
 */
class TenderController extends Controller
{
    public function index(TenderIndexRequest $request): View
    {
        $this->authorize('viewAny', Tender::class);

        $company = $this->company();
        $filters = $request->filters();
        $counts = Tender::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n);

        return view('tenders.index', [
            'tenders' => $this->query($filters, $company)->with('publicBody')->withResultCounts()->paginate(20)->withQueryString(),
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
            'publicBodies' => PublicBody::query()->orderBy('name')->orderBy('uasg')->get(['id', 'uuid', 'name', 'uasg']),
        ]);
    }

    public function export(TenderIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', Tender::class);

        $company = $this->company();
        $filters = $request->filters();
        $query = $this->query($filters, $company);

        $audit->log('tenders.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count()]);

        $query->with(['publicBody', 'creator:id,name', 'documents:id,tender_id,valid_until', 'generalDocuments:id,valid_until'])->withResultCounts();
        $timezone = $company->timezone();

        return CsvExporter::download(
            'editais-'.now($timezone)->format('Y-m-d').'.csv',
            array_map(fn (string $f) => __('tenders.export.'.$f), ['number', 'public_body', 'uasg', 'object', 'portal', 'session', 'timezone', 'status', 'items', 'informed', 'won', 'documents', 'documents_alert', 'created_by', 'created_at']),
            $query,
            fn (Tender $t) => [
                $t->number,
                $t->publicBody->name,
                $t->publicBody->uasg,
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
            ],
        );
    }

    public function create(): View
    {
        $this->authorize('create', Tender::class);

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
        $tender->load(['publicBody', 'creator:id,name', 'items.product', 'documents', 'generalDocuments']);

        return view('tenders.show', [
            'tender' => $tender,
            'company' => $company,
            'alerts' => TenderDocumentAlerts::for($tender, $company),
            'informed' => $tender->items->filter->isLocked()->count(),
        ]);
    }

    public function edit(Tender $tender): View
    {
        $this->authorize('update', $tender);

        $tender->load(['items.product']);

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
    private function query(array $filters, Company $company): Builder
    {
        return Tender::query()->filter($filters, $company)->queueOrder();
    }

    private function form(Tender $tender): View
    {
        $company = $this->company();
        $resolver = app(PermissionResolver::class);
        $user = request()->user();

        return view('tenders.form', [
            'tender' => $tender,
            'company' => $company,
            'publicBodies' => PublicBody::query()->orderBy('name')->orderBy('uasg')->get(['id', 'uuid', 'name', 'buying_unit', 'uasg']),
            'products' => Product::query()->orderBy('name')->get(['id', 'uuid', 'name', 'unit', 'type']),
            'canCreatePublicBody' => $resolver->allows($user, Module::PublicBodies, 'create'),
            'canCreateProduct' => $resolver->allows($user, Module::Products, 'create'),
            'nowLocal' => now($company->timezone())->format('Y-m-d\TH:i'),
        ]);
    }

    private function company(): Company
    {
        return request()->user()->company;
    }
}

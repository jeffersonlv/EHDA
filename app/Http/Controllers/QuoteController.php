<?php

namespace App\Http\Controllers;

use App\Enums\QuoteStatus;
use App\Enums\TenderStatus;
use App\Http\Requests\Lists\QuoteIndexRequest;
use App\Http\Requests\Quotes\StoreQuoteRequest;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Services\AuditLogger;
use App\Services\Quotes\QuoteAnswerService;
use App\Services\Quotes\QuoteRequestService;
use App\Services\Trash\TrashService;
use App\Support\CsvExporter;
use App\Support\Quotes\QuoteCsv;
use App\Support\Quotes\QuoteVisibility;
use App\Support\Undo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Orçamentos (M3): lista com abas, solicitar (um orçamento por fornecedor), detalhe/devolutiva
 * (QuoteAnswerController), exclusão e CSV. Regras nos serviços; aqui só autoriza, valida e redireciona.
 *
 * Regra do M1 (SEC1-01): dado de outro módulo depende do "Ver" daquele módulo (QuoteVisibility);
 * as opções dos filtros vêm dos próprios orçamentos, nunca do catálogo inteiro.
 */
class QuoteController extends Controller
{
    public function index(QuoteIndexRequest $request): View
    {
        $this->authorize('viewAny', Quote::class);

        $company = $this->company();
        $see = QuoteVisibility::for($request->user());
        $filters = $request->filters();

        $counts = Quote::query()->filter($filters, $company, $see->tenders, applyTab: false)->toBase()
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n);

        return view('quotes.index', [
            'quotes' => $this->query($filters, $company, $see)
                ->with(['product:id,uuid,name', 'supplier:id,uuid,name', ...($see->suppliers ? ['contact'] : []), ...($see->tenders ? ['tenderItem.tender'] : [])])
                ->paginate(20)->withQueryString(),
            'filters' => $filters,
            'company' => $company,
            'see' => $see,
            'counts' => [
                'all' => $counts->sum(),
                'awaiting' => $counts->get(QuoteStatus::Awaiting->value, 0),
                'answered' => $counts->get(QuoteStatus::Answered->value, 0),
            ],
            'overall' => Quote::query()->count(),
            'products' => Product::query()->whereIn('id', Quote::query()->select('product_id'))->orderBy('name')->get(['id', 'uuid', 'name']),
            'suppliers' => Supplier::query()->whereIn('id', Quote::query()->select('supplier_id'))->orderBy('name')->get(['id', 'uuid', 'name']),
            'tenders' => $see->tenders
                ? Tender::query()->whereIn('id', TenderItem::query()->select('tender_id')->whereIn('id', Quote::query()->select('tender_item_id')))->orderBy('number')->get(['id', 'uuid', 'number'])
                : collect(),
        ]);
    }

    public function export(QuoteIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', Quote::class);

        $company = $this->company();
        $see = QuoteVisibility::for($request->user());
        $filters = $request->filters();
        $query = $this->query($filters, $company, $see);
        $columns = QuoteCsv::listColumns($see);

        $audit->log('quotes.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count()]);

        $query->with(['product:id,name', 'supplier:id,name', 'requester:id,name', ...($see->suppliers ? ['contact'] : []), ...($see->tenders ? ['tenderItem.tender'] : [])]);

        return CsvExporter::download(
            'orcamentos-'.now($company->timezone())->format('Y-m-d').'.csv',
            QuoteCsv::header($columns),
            $query,
            fn (Quote $q) => QuoteCsv::row($q, $columns, $company),
        );
    }

    public function create(): View
    {
        $this->authorize('create', Quote::class);

        $company = $this->company();
        $see = QuoteVisibility::for(request()->user());
        $query = request()->query();

        $item = $see->tenders && is_string($query['tender_item'] ?? null)
            ? TenderItem::query()->with(['tender:id,uuid,number', 'product'])->where('uuid', $query['tender_item'])->first()
            : null;
        $product = $item?->product ?? (is_string($query['product'] ?? null) ? Product::query()->where('uuid', $query['product'])->first() : null);
        $preselected = is_string($query['supplier'] ?? null) ? Supplier::query()->where('uuid', $query['supplier'])->first() : null;

        $all = (bool) ($query['all'] ?? false);
        $suppliers = collect();

        if ($product !== null) {
            $base = Supplier::query()->where('active', true)->with('contacts')->orderBy('name')->limit(200);
            $linked = (clone $base)->whereHas('products', fn (Builder $q) => $q->whereKey($product->getKey()))->get();

            // Fornecedor pedido pela URL que não é do produto: abre a lista completa (D6).
            $all = $all || ($preselected !== null && $preselected->active && ! $linked->contains('id', $preselected->id));
            $suppliers = $all ? $base->get() : $linked;
        }

        $waiting = $product === null ? collect() : Quote::query()->where('product_id', $product->getKey())
            ->where('status', QuoteStatus::Awaiting->value)->toBase()
            ->selectRaw('supplier_id, min(requested_at) as since')->groupBy('supplier_id')->pluck('since', 'supplier_id');

        return view('quotes.create', [
            'company' => $company,
            'see' => $see,
            'products' => Product::query()->orderBy('name')->get(['id', 'uuid', 'name', 'unit']),
            'product' => $product,
            'item' => $item !== null && $product !== null && $item->product_id === $product->getKey() ? $item : null,
            'items' => $see->tenders && $product !== null
                ? TenderItem::query()->with('tender:id,uuid,number')->where('product_id', $product->getKey())
                    ->whereHas('tender', fn (Builder $q) => $q->whereIn('status', [TenderStatus::Scheduled->value, TenderStatus::Pending->value]))
                    ->orderBy('tender_id')->orderBy('number')->limit(100)->get()
                : collect(),
            'suppliers' => $suppliers,
            'waiting' => $waiting,
            'preselected' => $preselected?->uuid,
            'showAll' => $all,
            'today' => $company->today()->toDateString(),
        ]);
    }

    public function store(StoreQuoteRequest $request, QuoteRequestService $service): RedirectResponse
    {
        $this->authorize('create', Quote::class);

        $quotes = $service->request($request->quoteData(), $request->user());

        return redirect()->route('quotes.index', ['tab' => 'awaiting', 'product' => $request->validated('product')])
            ->with('status', trans_choice('quotes.flash.created', $quotes->count(), ['count' => $quotes->count(), 'codes' => $quotes->map->code()->implode(', ')]));
    }

    public function destroy(Quote $quote, QuoteAnswerService $service): RedirectResponse
    {
        $this->authorize('delete', $quote);

        $code = $quote->code();
        $service->delete($quote);

        return redirect()->route('quotes.index')->with('undo', Undo::flash(route('quotes.restore', $quote), __('app.trash.deleted', ['name' => $code])));
    }

    public function restore(Quote $quote, TrashService $trash): RedirectResponse
    {
        $this->authorize('delete', $quote);

        if ($error = $trash->restore($quote)) {
            return back()->with('error', __($error));
        }

        return redirect()->route('quotes.index')->with('status', __('app.trash.restored', ['name' => $quote->code()]));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters, Company $company, QuoteVisibility $see): Builder
    {
        return Quote::query()->filter($filters, $company, $see->tenders)->listOrder();
    }

    private function company(): Company
    {
        return request()->user()->company;
    }
}

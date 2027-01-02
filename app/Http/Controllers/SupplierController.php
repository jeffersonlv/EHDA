<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Http\Requests\Lists\SupplierIndexRequest;
use App\Http\Requests\Suppliers\SupplierRequest;
use App\Models\Product;
use App\Models\Segment;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Services\Kanban\CardLinks;
use App\Services\Permissions\PermissionResolver;
use App\Services\Suppliers\SupplierService;
use App\Services\Trash\TrashService;
use App\Support\CsvExporter;
use App\Support\Undo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fornecedores + contatos (ADR-0005). Contatos não têm rota própria (D1).
 */
class SupplierController extends Controller
{
    public function index(SupplierIndexRequest $request): View
    {
        $this->authorize('viewAny', Supplier::class);

        $filters = $request->filters();
        $canSeeProducts = $this->canSeeProducts();

        return view('suppliers.index', [
            'suppliers' => $this->query($filters)->paginate(20)->withQueryString(),
            'filters' => $filters,
            'canSeeProducts' => $canSeeProducts,
            'segments' => $canSeeProducts ? Segment::query()->orderBy('name')->get(['id', 'uuid', 'name']) : collect(),
            'products' => $canSeeProducts ? Product::query()->orderBy('name')->get(['id', 'uuid', 'name']) : collect(),
        ]);
    }

    public function export(SupplierIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', Supplier::class);

        $filters = $request->filters();
        $query = $this->query($filters);
        // QA1-01/SEC1-01: nomes de produtos só para quem pode Ver produtos (segmentos ficam — Y8).
        $canSeeProducts = $this->canSeeProducts();
        $columns = ['name', 'legal_name', 'cnpj', 'segments', 'primary_contact', 'phone', 'mobile', 'email', 'products', 'status'];

        if (! $canSeeProducts) {
            $columns = array_values(array_diff($columns, ['products']));
        }

        $audit->log('suppliers.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count()]);

        return CsvExporter::download(
            'fornecedores-'.now()->format('Y-m-d').'.csv',
            array_map(fn (string $f) => __('suppliers.export.'.$f), $columns),
            $query,
            fn (Supplier $s) => array_values(array_filter([
                $s->name,
                $s->legal_name,
                $s->formattedCnpj(),
                $s->segments()->pluck('name')->implode(', '),
                $s->primaryContact?->name,
                $s->primaryContact?->phone,
                $s->primaryContact?->mobile,
                $s->primaryContact?->email,
                $canSeeProducts ? $s->products->pluck('name')->implode(', ') : false,
                $s->active ? __('suppliers.status.active') : __('suppliers.status.inactive'),
            ], fn ($value) => $value !== false)),
        );
    }

    public function create(): View
    {
        $this->authorize('create', Supplier::class);

        $supplier = new Supplier;
        $supplier->setRelation('contacts', collect());
        $supplier->setRelation('products', collect());

        return $this->form($supplier, true);
    }

    public function store(SupplierRequest $request, SupplierService $service): RedirectResponse
    {
        $this->authorize('create', Supplier::class);

        $supplier = $service->save(new Supplier, $request->validated());

        return redirect()->route('suppliers.show', $supplier)->with('status', __('suppliers.flash.created'));
    }

    public function show(Supplier $supplier): View
    {
        $this->authorize('view', $supplier);

        $supplier->load(['contacts', 'catalogItems', 'products' => fn (BelongsToMany $q) => $q->with('segment')->orderBy('name')]);

        return $this->form($supplier, request()->user()->can('update', $supplier))
            ->with('kanbanCards', CardLinks::visibleFor('supplier_id', $supplier->getKey(), request()->user()));
    }

    public function update(SupplierRequest $request, Supplier $supplier, SupplierService $service): RedirectResponse
    {
        $this->authorize('update', $supplier);

        $service->save($supplier, $request->validated());

        return redirect()->route('suppliers.show', $supplier)->with('status', __('suppliers.flash.updated'));
    }

    public function destroy(Supplier $supplier, SupplierService $service): RedirectResponse
    {
        $this->authorize('delete', $supplier);

        $name = $supplier->name;
        $service->delete($supplier);

        return redirect()->route('suppliers.index')->with('undo', Undo::flash(route('suppliers.restore', $supplier), __('app.trash.deleted', ['name' => $name])));
    }

    public function restore(Supplier $supplier, TrashService $trash): RedirectResponse
    {
        $this->authorize('delete', $supplier);

        if ($error = $trash->restore($supplier)) {
            return back()->with('error', __($error));
        }

        return redirect()->route('suppliers.index')->with('status', __('app.trash.restored', ['name' => $supplier->name]));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters): Builder
    {
        return Supplier::query()
            ->filter($filters)
            ->with(['primaryContact', 'products' => fn (BelongsToMany $q) => $q->with('segment')->orderBy('name')])
            ->withCount('catalogItems')
            ->orderBy('name')
            ->orderBy('id');
    }

    private function canSeeProducts(): bool
    {
        return app(PermissionResolver::class)->allows(request()->user(), Module::Products);
    }

    private function form(Supplier $supplier, bool $canSave): View
    {
        $canSeeProducts = $this->canSeeProducts();

        return view('suppliers.show', [
            'supplier' => $supplier,
            'canSave' => $canSave,
            'canSeeProducts' => $canSeeProducts,
            'availableProducts' => $canSeeProducts
                ? Product::query()->with('segment')->orderBy('name')->get()
                : collect(),
        ]);
    }
}

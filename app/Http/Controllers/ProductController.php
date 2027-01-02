<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Enums\ProductType;
use App\Http\Requests\Lists\ProductIndexRequest;
use App\Http\Requests\Products\ProductRequest;
use App\Models\Product;
use App\Models\Segment;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Services\Kanban\CardLinks;
use App\Services\Permissions\PermissionResolver;
use App\Services\Products\ProductService;
use App\Services\Trash\TrashService;
use App\Support\CsvExporter;
use App\Support\Undo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Produtos e serviços (M1), com a coluna de segmentos.
 */
class ProductController extends Controller
{
    public function index(ProductIndexRequest $request): View
    {
        $this->authorize('viewAny', Product::class);

        $filters = $request->filters();
        $segments = Segment::query()->withCount('products')->orderBy('name')->get();
        $canSeeSuppliers = $this->canSeeSuppliers();

        return view('products.index', [
            'products' => $this->query($filters, $canSeeSuppliers)->when($canSeeSuppliers, fn ($q) => $q->withCount('suppliers'))->paginate(20)->withQueryString(),
            'canSeeSuppliers' => $canSeeSuppliers,
            'segments' => $segments,
            'currentSegment' => isset($filters['segment']) ? $segments->firstWhere('uuid', $filters['segment']) : null,
            'totalProducts' => $segments->sum('products_count'),
            'filters' => $filters,
            'types' => ProductType::cases(),
        ]);
    }

    public function export(ProductIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', Product::class);

        $filters = $request->filters();
        // QA1-01/SEC1-01: nomes de fornecedores só para quem pode Ver fornecedores.
        $canSeeSuppliers = $this->canSeeSuppliers();
        $query = $this->query($filters, $canSeeSuppliers);
        $columns = $canSeeSuppliers
            ? ['name', 'type', 'segment', 'unit', 'suppliers', 'description', 'specification']
            : ['name', 'type', 'segment', 'unit', 'description', 'specification'];

        $audit->log('products.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count()]);

        return CsvExporter::download(
            'produtos-'.now()->format('Y-m-d').'.csv',
            array_map(fn (string $f) => __('products.export.'.$f), $columns),
            $query,
            fn (Product $p) => array_values(array_filter([
                $p->name,
                $p->type->label(),
                $p->segment->name,
                $p->unit,
                $canSeeSuppliers ? $p->suppliers->pluck('name')->implode(', ') : false,
                $p->description,
                $p->specification,
            ], fn ($value) => $value !== false)),
        );
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Product::class);

        $product = new Product(['type' => ProductType::Product]);
        $segment = is_string($request->query('segment')) ? Segment::query()->where('uuid', $request->query('segment'))->first() : null;

        return $this->form($product, $segment?->uuid, true);
    }

    public function store(ProductRequest $request, ProductService $service): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Product::class);

        $product = $this->createOrFail(fn () => $service->save(new Product, $request->validated()));

        // A01: cadastro rápido dentro do formulário do edital (mesma rota, mesma validação e auditoria).
        if ($request->expectsJson()) {
            $product->load('segment:id,name');

            return response()->json([
                'uuid' => $product->uuid,
                'name' => $product->name,
                'unit' => $product->unit,
                'type' => $product->type->value,
                'type_label' => $product->type->label(),
                'segment' => $product->segment->name,
            ], 201);
        }

        return redirect()->route('products.index', ['segment' => $product->segment()->value('uuid')])->with('status', __('products.flash.created'));
    }

    public function edit(Product $product): View
    {
        $this->authorize('view', $product);

        $product->load(['segment', 'suppliers' => fn (BelongsToMany $q) => $q->orderBy('name')]);

        return $this->form($product, $product->segment->uuid, request()->user()->can('update', $product))
            ->with('kanbanCards', CardLinks::visibleFor('product_id', $product->getKey(), request()->user()));
    }

    public function update(ProductRequest $request, Product $product, ProductService $service): RedirectResponse
    {
        $this->authorize('update', $product);

        $service->save($product, $request->validated());

        return redirect()->route('products.index', ['segment' => $product->segment()->value('uuid')])->with('status', __('products.flash.updated'));
    }

    public function destroy(Product $product, ProductService $service): RedirectResponse
    {
        $this->authorize('delete', $product);

        $name = $product->name;
        $service->delete($product);

        return redirect()->route('products.index')->with('undo', Undo::flash(route('products.restore', $product), __('app.trash.deleted', ['name' => $name])));
    }

    public function restore(Product $product, TrashService $trash): RedirectResponse
    {
        $this->authorize('delete', $product);

        if ($error = $trash->restore($product)) {
            return back()->with('error', __($error));
        }

        return redirect()->route('products.index')->with('status', __('app.trash.restored', ['name' => $product->name]));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(array $filters, bool $withSuppliers): Builder
    {
        return Product::query()
            ->filter($filters)
            ->with($withSuppliers ? ['segment', 'suppliers' => fn (BelongsToMany $q) => $q->orderBy('name')] : ['segment'])
            ->orderBy('name')
            ->orderBy('id');
    }

    private function canSeeSuppliers(): bool
    {
        return app(PermissionResolver::class)->allows(request()->user(), Module::Suppliers);
    }

    private function form(Product $product, ?string $segmentUuid, bool $canSave): View
    {
        $canSeeSuppliers = $this->canSeeSuppliers();

        return view('products.form', [
            'product' => $product,
            'segments' => Segment::query()->orderBy('name')->get(),
            'segmentUuid' => $segmentUuid,
            'types' => ProductType::cases(),
            'canSave' => $canSave,
            'canSeeSuppliers' => $canSeeSuppliers,
            'suppliers' => $canSeeSuppliers ? Supplier::query()->orderBy('name')->get(['id', 'uuid', 'name', 'cnpj']) : collect(),
        ]);
    }
}

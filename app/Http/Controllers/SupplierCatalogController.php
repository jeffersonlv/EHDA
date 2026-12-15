<?php

namespace App\Http\Controllers;

use App\Http\Requests\Suppliers\SupplierCatalogRequest;
use App\Models\Supplier;
use App\Models\SupplierCatalogItem;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentStorage;
use App\Services\Suppliers\SupplierCatalogService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Catálogo do fornecedor (arquivos ou links). Item de outro fornecedor → 404.
 */
class SupplierCatalogController extends Controller
{
    public function store(SupplierCatalogRequest $request, Supplier $supplier, SupplierCatalogService $service): RedirectResponse
    {
        $this->authorize('update', $supplier);

        $service->add($supplier, $request->catalogData(), $request->file('catalog_file'));

        return redirect()->route('suppliers.show', $supplier)->withFragment('catalogo')->with('status', __('suppliers.catalog.flash.created'));
    }

    public function download(Supplier $supplier, SupplierCatalogItem $item, DocumentStorage $storage, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('view', $supplier);
        abort_unless($item->supplier_id === $supplier->getKey() && $item->isFile(), 404);

        $audit->log('supplier_catalog.downloaded', $item);

        return $storage->downloadFile((string) $item->path, (string) $item->original_name, $supplier->company()->firstOrFail(), DocumentStorage::CATALOG);
    }

    public function view(Supplier $supplier, SupplierCatalogItem $item, DocumentStorage $storage, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('view', $supplier);
        abort_unless($item->supplier_id === $supplier->getKey() && $item->canPreview(), 404);

        $audit->log('supplier_catalog.viewed', $item);

        return $storage->viewFile((string) $item->path, (string) $item->original_name, $supplier->company()->firstOrFail(), DocumentStorage::CATALOG);
    }

    public function destroy(Supplier $supplier, SupplierCatalogItem $item, SupplierCatalogService $service): RedirectResponse
    {
        $this->authorize('update', $supplier);
        abort_unless($item->supplier_id === $supplier->getKey(), 404);

        $service->delete($item);

        return redirect()->route('suppliers.show', $supplier)->withFragment('catalogo')->with('status', __('suppliers.catalog.flash.deleted'));
    }
}

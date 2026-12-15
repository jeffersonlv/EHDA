<?php

namespace App\Services\Suppliers;

use App\Models\Supplier;
use App\Models\SupplierCatalogItem;
use App\Rules\CatalogFile;
use App\Services\Documents\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Itens do catálogo do fornecedor. Arquivos passam pelo DocumentStorage (cota, nome UUID, pasta da empresa);
 * a exclusão apaga o arquivo só depois do commit.
 */
class SupplierCatalogService
{
    public function __construct(private readonly DocumentStorage $storage) {}

    /**
     * @param  array{name: ?string, description: ?string, url: ?string}  $data
     */
    public function add(Supplier $supplier, array $data, ?UploadedFile $file = null): SupplierCatalogItem
    {
        $attributes = ['name' => $data['name'] ?? null, 'description' => $data['description'] ?? null];

        if ($file === null) {
            $item = new SupplierCatalogItem([...$attributes, 'kind' => SupplierCatalogItem::KIND_LINK, 'url' => $data['url']]);
            $item->supplier_id = $supplier->getKey();
            $item->responsibility_accepted_at = now();
            $item->save();

            return $item;
        }

        $extension = CatalogFile::detect($file) ?? throw ValidationException::withMessages(['catalog_file' => __('validation.catalog_file')]);

        return $this->storage->createWithQuota(
            $supplier->company()->firstOrFail(),
            $file,
            function (?array $stored) use ($supplier, $attributes) {
                $item = new SupplierCatalogItem([...$attributes, 'kind' => SupplierCatalogItem::KIND_FILE]);
                $item->supplier_id = $supplier->getKey();
                $item->forceFill($stored);
                $item->responsibility_accepted_at = now();
                $item->save();

                return $item;
            },
            DocumentStorage::CATALOG,
            extension: $extension,
        );
    }

    /**
     * Remove o item; o arquivo (se houver) sai do disco depois do commit.
     */
    public function delete(SupplierCatalogItem $item): void
    {
        DB::transaction(function () use ($item) {
            $path = $item->path;
            $item->delete();

            DB::afterCommit(fn () => $this->storage->discard($path));
        });
    }
}

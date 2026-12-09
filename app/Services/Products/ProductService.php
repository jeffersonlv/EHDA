<?php

namespace App\Services\Products;

use App\Models\Product;
use App\Models\Segment;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Services\Trash\TrashService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grava produto/serviço e o vínculo com fornecedores em transação.
 * Segmento e fornecedores são resolvidos pelo UUID com o escopo da empresa.
 */
class ProductService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DeletionGuard $guard,
        private readonly TrashService $trash,
    ) {}

    /**
     * @param  array<string, mixed>  $data  dados validados pelo ProductRequest
     */
    public function save(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $segment = Segment::query()->where('uuid', $data['segment'])->first()
                ?? throw ValidationException::withMessages(['segment' => __('validation.exists', ['attribute' => __('validation.attributes.segment')])]);

            $product->fill(array_intersect_key($data, array_flip(['name', 'type', 'unit', 'description', 'specification'])));
            $product->segment_id = $segment->getKey();
            $this->trash->purgeTwins(Product::class, 'name', $product->name, $product->getKey());
            $product->save();

            if (array_key_exists('supplier_uuids', $data)) {
                $this->syncSuppliers($product, $data['supplier_uuids'] ?? []);
            }

            return $product;
        });
    }

    public function delete(Product $product): void
    {
        $this->guard->delete($product);
    }

    /**
     * @param  list<string>  $uuids
     */
    private function syncSuppliers(Product $product, array $uuids): void
    {
        $uuids = array_values(array_unique($uuids));
        $ids = Supplier::query()->whereIn('uuid', $uuids)->pluck('id', 'uuid');

        if ($ids->count() !== count($uuids)) {
            throw ValidationException::withMessages(['supplier_uuids' => __('validation.exists', ['attribute' => __('validation.attributes.supplier_uuids')])]);
        }

        $result = $product->suppliers()->sync($ids->values()->all());

        if ($result['attached'] !== [] || $result['detached'] !== []) {
            $this->audit->log('products.suppliers_synced', $product, [
                'attached' => Supplier::query()->whereKey($result['attached'])->pluck('uuid')->all(),
                'detached' => Supplier::query()->whereKey($result['detached'])->pluck('uuid')->all(),
            ]);
        }
    }
}

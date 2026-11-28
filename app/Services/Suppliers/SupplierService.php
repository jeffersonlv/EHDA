<?php

namespace App\Services\Suppliers;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grava fornecedor + contatos + produtos numa transação (D1, D2, ADR-0005).
 *
 * Regra do principal: 0 contatos ⇒ 0 principais; ≥ 1 ⇒ exatamente 1 (o indicado,
 * senão o primeiro do envio). Vínculos só com produtos da mesma empresa.
 */
class SupplierService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DeletionGuard $guard,
    ) {}

    /**
     * @param  array<string, mixed>  $data  dados validados pelo SupplierRequest
     */
    public function save(Supplier $supplier, array $data): Supplier
    {
        return DB::transaction(function () use ($supplier, $data) {
            if ($supplier->exists) {
                $supplier->newQuery()->whereKey($supplier->getKey())->lockForUpdate()->first();
            }

            $supplier->fill(array_intersect_key($data, array_flip(['name', 'legal_name', 'cnpj', 'active'])));
            $supplier->save();

            if (array_key_exists('contacts', $data)) {
                $this->syncContacts($supplier, $data['contacts'] ?? [], $data['primary_contact'] ?? null);
            }

            if (array_key_exists('product_uuids', $data)) {
                $this->syncProducts($supplier, $data['product_uuids'] ?? []);
            }

            return $supplier;
        });
    }

    public function delete(Supplier $supplier): void
    {
        $this->guard->delete($supplier);
    }

    /**
     * @param  list<array<string, mixed>>  $contacts
     */
    private function syncContacts(Supplier $supplier, array $contacts, mixed $primary): void
    {
        $existing = SupplierContact::query()->where('supplier_id', $supplier->getKey())->get()->keyBy('uuid');
        $kept = [];
        $ordered = [];

        foreach (array_values($contacts) as $row) {
            $uuid = $row['uuid'] ?? null;

            if ($uuid !== null) {
                // Conferido de novo aqui (o Form Request já restringe ao fornecedor).
                $contact = $existing->get($uuid) ?? throw ValidationException::withMessages(['contacts' => __('validation.exists', ['attribute' => __('validation.attributes.contacts')])]);
            } else {
                $contact = new SupplierContact;
                $contact->supplier_id = $supplier->getKey();
            }

            $contact->fill([
                'name' => $row['name'],
                'phone' => $row['phone'] ?? null,
                'mobile' => $row['mobile'] ?? null,
                'email' => $row['email'] ?? null,
            ]);
            $contact->save();

            $kept[] = $contact->getKey();
            $ordered[] = $contact;
        }

        foreach ($existing as $contact) {
            if (! in_array($contact->getKey(), $kept, true)) {
                $contact->delete();
            }
        }

        $index = is_numeric($primary) ? (int) $primary : null;
        $chosen = $ordered[$index ?? 0] ?? ($ordered[0] ?? null);

        foreach ($ordered as $contact) {
            $isPrimary = $chosen !== null && $contact->is($chosen);

            if ((bool) $contact->is_primary !== $isPrimary) {
                $contact->is_primary = $isPrimary;
                $contact->save();
            }
        }
    }

    /**
     * @param  list<string>  $uuids
     */
    private function syncProducts(Supplier $supplier, array $uuids): void
    {
        $uuids = array_values(array_unique($uuids));
        $ids = Product::query()->whereIn('uuid', $uuids)->pluck('id', 'uuid');

        if ($ids->count() !== count($uuids)) {
            throw ValidationException::withMessages(['product_uuids' => __('validation.exists', ['attribute' => __('validation.attributes.product_uuids')])]);
        }

        $result = $supplier->products()->sync($ids->values()->all());

        if ($result['attached'] !== [] || $result['detached'] !== []) {
            $this->audit->log('suppliers.products_synced', $supplier, [
                'attached' => Product::query()->whereKey($result['attached'])->pluck('uuid')->all(),
                'detached' => Product::query()->whereKey($result['detached'])->pluck('uuid')->all(),
            ]);
        }
    }
}

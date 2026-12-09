<?php

namespace App\Services\Suppliers;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Services\Trash\TrashService;
use Illuminate\Support\Collection;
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
        private readonly TrashService $trash,
    ) {}

    /**
     * @param  array<string, mixed>  $data  dados validados pelo SupplierRequest
     */
    public function save(Supplier $supplier, array $data): Supplier
    {
        if ($supplier->exists && array_key_exists('contacts', $data)) {
            $this->assertContactsRemovable($supplier, $data['contacts'] ?? []);
        }

        return DB::transaction(function () use ($supplier, $data) {
            if ($supplier->exists) {
                $supplier->newQuery()->whereKey($supplier->getKey())->lockForUpdate()->first();
            }

            $supplier->fill(array_intersect_key($data, array_flip(['name', 'legal_name', 'cnpj', 'active'])));
            $this->trash->purgeTwins(Supplier::class, 'cnpj', $supplier->cnpj, $supplier->getKey());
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

    /**
     * M3 (tabela 2.7): contato usado em orçamento não sai. Conferido antes de qualquer gravação;
     * a tentativa é auditada (só o UUID do contato, sem nome — SEC1-06) e nada muda.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function assertContactsRemovable(Supplier $supplier, array $rows): void
    {
        $kept = array_values(array_filter(array_map(fn ($row) => $row['uuid'] ?? null, $rows)));
        $removed = SupplierContact::query()->where('supplier_id', $supplier->getKey())->whereNotIn('uuid', $kept)
            ->withCount('quotes')->get()->filter(fn (SupplierContact $c) => $c->quotes_count > 0);

        if ($removed->isEmpty()) {
            return;
        }

        foreach ($removed as $contact) {
            $this->audit->log('supplier_contacts.delete_blocked', $contact, ['reasons' => ['quotes' => $contact->quotes_count]]);
        }

        $contact = $removed->first();

        throw ValidationException::withMessages(['contacts' => trans_choice('quotes.blockers.contact', $contact->quotes_count, ['name' => $contact->name, 'count' => $contact->quotes_count])]);
    }

    /**
     * S-04: os contatos saem pelo Eloquent (um "supplier_contacts.deleted" cada na auditoria)
     * antes do fornecedor; a FK cascade fica só como rede de segurança.
     */
    public function delete(Supplier $supplier): void
    {
        // Soft delete: contatos ficam com o fornecedor até o desfazer expirar (TrashService::purge).
        $this->guard->delete($supplier);
    }

    /**
     * @param  list<array<string, mixed>>  $contacts
     */
    private function syncContacts(Supplier $supplier, array $contacts, mixed $primary): void
    {
        $existing = SupplierContact::query()->where('supplier_id', $supplier->getKey())->get()->keyBy('uuid');
        $rows = array_values($contacts);
        $primaryIndex = $this->primaryIndex($rows, $existing, $primary);
        $kept = [];

        // Primeiro tira o principal de quem deixa de ser, para nunca haver dois ao mesmo tempo.
        foreach ($rows as $index => $row) {
            $contact = isset($row['uuid']) ? $existing->get($row['uuid']) : null;

            if ($contact !== null && $contact->is_primary && $index !== $primaryIndex) {
                $contact->is_primary = false;
                $contact->save();
            }
        }

        foreach ($rows as $index => $row) {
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
                'mobile_is_whatsapp' => (bool) ($row['mobile_is_whatsapp'] ?? false),
                'mobile' => $row['mobile'] ?? null,
                'email' => $row['email'] ?? null,
            ]);
            $contact->is_primary = $index === $primaryIndex;
            $contact->save();

            $kept[] = $contact->getKey();
        }

        foreach ($existing as $contact) {
            if (! in_array($contact->getKey(), $kept, true)) {
                app(TrashService::class)->clearTrashedQuotes('contact_id', $contact->getKey());
                $contact->delete();
            }
        }
    }

    /**
     * Índice do principal: o indicado; senão o principal atual se continuar; senão o contato
     * mais antigo que continua (D2); senão o primeiro do envio.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<string, SupplierContact>  $existing
     */
    private function primaryIndex(array $rows, Collection $existing, mixed $primary): int
    {
        if (is_numeric($primary) && isset($rows[(int) $primary])) {
            return (int) $primary;
        }

        $oldest = null;

        foreach ($rows as $index => $row) {
            $contact = isset($row['uuid']) ? $existing->get($row['uuid']) : null;

            if ($contact === null) {
                continue;
            }

            if ($contact->is_primary) {
                return $index;
            }

            if ($oldest === null || $contact->getKey() < $existing->get($rows[$oldest]['uuid'])->getKey()) {
                $oldest = $index;
            }
        }

        return $oldest ?? 0;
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

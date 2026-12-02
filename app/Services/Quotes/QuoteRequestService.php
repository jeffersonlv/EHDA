<?php

namespace App\Services\Quotes;

use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\TenderItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Solicitar orçamento (M3, plano 2.3): um orçamento por fornecedor, todos na mesma transação.
 * Produto, item de edital, fornecedores e contatos chegam por UUID e são resolvidos no escopo
 * da empresa; o contato tem de ser do fornecedor escolhido. Não cria vínculo produto ↔ fornecedor (D6).
 */
class QuoteRequestService
{
    public function __construct(private readonly QuoteNumberer $numberer) {}

    /**
     * @param  array<string, mixed>  $data  validado pelo StoreQuoteRequest
     * @return Collection<int, Quote>
     */
    public function request(array $data, User $user): Collection
    {
        return DB::transaction(function () use ($data, $user) {
            $product = Product::query()->where('uuid', $data['product'])->first()
                ?? throw $this->invalid('product');

            $item = null;

            if (! empty($data['tender_item'])) {
                $item = TenderItem::query()->where('uuid', $data['tender_item'])->first()
                    ?? throw $this->invalid('tender_item');

                if ($item->product_id !== $product->getKey()) {
                    throw ValidationException::withMessages(['tender_item' => __('quotes.validation.item_other_product')]);
                }
            }

            $unit = collect([$data['unit'] ?? null, $item?->unit, $product->unit])
                ->map(fn ($u) => trim((string) $u))
                ->first(fn (string $u) => $u !== '');

            if ($unit === null) {
                throw ValidationException::withMessages(['unit' => __('quotes.validation.unit_required')]);
            }

            $uuids = array_values(array_unique($data['suppliers']));
            $suppliers = Supplier::query()->whereIn('uuid', $uuids)->get()->keyBy('uuid');

            if ($suppliers->count() !== count($uuids)) {
                throw $this->invalid('suppliers');
            }

            if ($suppliers->contains(fn (Supplier $s) => ! $s->active)) {
                throw ValidationException::withMessages(['suppliers' => __('quotes.validation.supplier_inactive')]);
            }

            $contacts = SupplierContact::query()
                ->whereIn('uuid', array_values(array_map('strval', $data['contacts'] ?? [])))
                ->get()->keyBy('uuid');

            $number = $this->numberer->next($user->company);
            $created = collect();

            foreach ($uuids as $uuid) {
                $supplier = $suppliers[$uuid];
                $contact = $contacts->get((string) ($data['contacts'][$uuid] ?? ''));

                if ($contact === null || $contact->supplier_id !== $supplier->getKey()) {
                    throw ValidationException::withMessages(["contacts.{$uuid}" => __('quotes.validation.contact_other_supplier')]);
                }

                $quote = new Quote([
                    'requested_at' => $data['requested_at'],
                    'reference_quantity' => $data['reference_quantity'],
                    'unit' => $unit,
                    'target_price' => $data['target_price'] ?? null,
                    'target_lead_time_days' => $data['target_lead_time_days'] ?? null,
                    'target_freight' => $data['target_freight'] ?? null,
                ]);
                $quote->forceFill([
                    'number' => $number++,
                    'product_id' => $product->getKey(),
                    'supplier_id' => $supplier->getKey(),
                    'contact_id' => $contact->getKey(),
                    'tender_item_id' => $item?->getKey(),
                    'requested_by' => $user->getKey(),
                    'status' => 'awaiting',
                ]);
                $quote->save();

                $created->push($quote);
            }

            return $created;
        });
    }

    private function invalid(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => __('validation.exists', ['attribute' => __('validation.attributes.'.$field)])]);
    }
}

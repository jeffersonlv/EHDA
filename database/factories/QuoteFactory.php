<?php

namespace Database\Factories;

use App\Enums\QuoteStatus;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\TenderItem;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoPdf;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Orçamento aguardando, com fornecedor e contato da mesma empresa do produto e número sequencial
 * por empresa (crie antes do actingAs()). Estados: answered(), withAttachment(), forTenderItem().
 *
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'company_id' => fn (array $attributes) => Product::withoutGlobalScopes()->findOrFail($attributes['product_id'])->company_id,
            'supplier_id' => fn (array $attributes) => Supplier::factory()->create(['company_id' => $attributes['company_id']])->getKey(),
            'contact_id' => function (array $attributes) {
                $supplier = Supplier::withoutGlobalScopes()->findOrFail($attributes['supplier_id']);

                return SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->getKey())->value('id')
                    ?? SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->getKey()])->getKey();
            },
            'number' => fn (array $attributes) => ((int) Quote::withoutGlobalScopes()->where('company_id', $attributes['company_id'])->max('number')) + 1,
            'requested_at' => CarbonImmutable::now('America/Sao_Paulo')->subDays(2)->toDateString(),
            'reference_quantity' => '400.000',
            'unit' => 'Galão',
            'status' => QuoteStatus::Awaiting,
        ];
    }

    public function forTenderItem(TenderItem $item): static
    {
        return $this->state(fn () => ['tender_item_id' => $item->getKey(), 'product_id' => $item->product_id, 'company_id' => $item->company_id,
            'reference_quantity' => $item->quantity, 'unit' => $item->unit]);
    }

    public function forSupplier(Supplier $supplier, ?SupplierContact $contact = null): static
    {
        return $this->state(fn () => [
            'supplier_id' => $supplier->getKey(),
            'company_id' => $supplier->company_id,
            'contact_id' => $contact?->getKey()
                ?? SupplierContact::withoutGlobalScopes()->where('supplier_id', $supplier->getKey())->value('id')
                ?? SupplierContact::factory()->primary()->create(['supplier_id' => $supplier->getKey()])->getKey(),
        ]);
    }

    /**
     * Respondido: response_days = answered_at − requested_at (padrão: 2 dias depois).
     */
    public function answered(string $price = '11.80', int $leadTime = 7, ?string $freight = '180.00', ?string $answeredAt = null): static
    {
        return $this->state(function (array $attributes) use ($price, $leadTime, $freight, $answeredAt) {
            $requested = CarbonImmutable::parse($attributes['requested_at']);
            $answered = $answeredAt !== null ? CarbonImmutable::parse($answeredAt) : $requested->addDays(2);

            return [
                'status' => QuoteStatus::Answered,
                'price' => $price,
                'lead_time_days' => $leadTime,
                'freight' => $freight,
                'tax_pct' => '12.00',
                'answered_at' => $answered->toDateString(),
                'response_days' => (int) $requested->diffInDays($answered),
            ];
        });
    }

    public function withAttachment(string $name = 'proposta.pdf'): static
    {
        return $this->state(function (array $attributes) use ($name) {
            $company = Company::query()->findOrFail($attributes['company_id']);
            $path = $company->storagePath().'/quotes/'.Str::uuid().'.pdf';
            Storage::disk('local')->put($path, DemoPdf::make('Proposta'));

            return ['datasheet_path' => $path, 'datasheet_original_name' => $name, 'datasheet_size' => (int) Storage::disk('local')->size($path)];
        });
    }
}

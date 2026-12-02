<?php

namespace Database\Seeders;

use App\Enums\QuoteStatus;
use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Orçamentos de demonstração do M3 (chamado pelo DatabaseSeeder depois dos editais).
 *
 * Empresa A: ORC-0231…0241 com o caso do protótipo (Detergente do PE 045/2026 item 1, 400 galões:
 * Limpamais menor preço e custo, Hidroclean menor prazo (Papel & Cia segue sem contato, como no M1), Cordeiro aguardando), um empate de preço
 * (Desinfetante), 4 aguardando e 2 PDFs. Empresa B: 2 orçamentos próprios. Datas relativas a hoje
 * no fuso da empresa; status, response_days e números coerentes; sem auditoria (não é ação de
 * usuário). Idempotente por (empresa, número).
 */
class QuotesSeeder
{
    public function run(Company $a, Company $b, User $userA, User $userB): void
    {
        AuditLogger::withoutModelEvents(function () use ($a, $b, $userA, $userB) {
            $this->companyA($a, $userA);
            $this->companyB($b, $userB);
        });
    }

    private function companyA(Company $company, User $user): void
    {
        $P = fn (string $name) => Product::query()->forCompany($company)->where('name', $name)->firstOrFail();
        $S = fn (string $name) => Supplier::query()->forCompany($company)->where('name', $name)->firstOrFail();
        $pe045 = Tender::query()->forCompany($company)->where('number', 'PE 045/2026')->firstOrFail();
        $item = fn (int $n) => TenderItem::query()->forCompany($company)->where('tender_id', $pe045->getKey())->where('number', $n)->firstOrFail();

        // número, produto, fornecedor, dias desde a solicitação, item do PE 045 (ou null), quantidade, [preço, prazo, frete, dias até responder, PDF], preço-alvo, contato não principal?
        $rows = [
            [231, 'Desinfetante lavanda 5 L', 'Brilho Sul Higiene', 20, 2, '300', ['8.90', 6, '150.00', 1, null]],
            [232, 'Desinfetante lavanda 5 L', 'Limpamais Distribuidora', 20, 2, '300', ['8.90', 9, '200.00', 3, null]],
            [233, 'Detergente neutro 5 L', 'Hidroclean Serviços', 6, 1, '400', ['12.40', 5, '0.00', 2, null]],
            [234, 'Detergente neutro 5 L', 'Limpamais Distribuidora', 8, 1, '400', ['11.20', 10, '320.00', 4, 'proposta_limpamais_detergente.pdf']],
            [235, 'Detergente neutro 5 L', 'Brilho Sul Higiene', 7, 1, '400', ['11.80', 7, '180.00', 3, 'ficha_tecnica_detergente.pdf']],
            [236, 'Desinfetante lavanda 5 L', 'Cordeiro Suprimentos', 12, 2, '300', null],
            [237, 'Luva de látex multiuso M', 'Brilho Sul Higiene', 5, null, '800', null],
            [238, 'Álcool 70% 1 L', 'Limpamais Distribuidora', 15, null, '600', ['6.35', 4, '90.00', 2, null]],
            [239, 'Papel A4 75 g', 'Cordeiro Suprimentos', 3, null, '180', null],
            [240, 'Copo descartável 200 ml', 'Limpamais Distribuidora', 40, null, '250', ['0.19', 8, '60.00', 5, null]],
            [241, 'Detergente neutro 5 L', 'Cordeiro Suprimentos', 2, 1, '400', null, '11.50'],
        ];

        foreach ($rows as $row) {
            [$number, $product, $supplier, $ago, $itemNumber, $quantity, $answer] = $row;
            $supplier = $S($supplier);
            $contacts = SupplierContact::query()->forCompany($company)->where('supplier_id', $supplier->getKey())->orderByDesc('is_primary')->orderBy('id')->get();
            // ORC-0241: o contato escolhido é o segundo (não o principal), como no protótipo.
            $contact = $number === 241 ? $contacts->last() : $contacts->first();
            $this->quote($company, $user, $number, $P($product), $supplier, $contact, $ago, $itemNumber ? $item($itemNumber) : null, $quantity, $answer, $row[7] ?? null);
        }
    }

    private function companyB(Company $company, User $user): void
    {
        $chair = Product::query()->forCompany($company)->where('name', 'Cadeira giratória com braços')->firstOrFail();
        $coffee = Product::query()->forCompany($company)->where('name', 'Café torrado e moído 500 g')->firstOrFail();
        $serraAzul = Supplier::query()->forCompany($company)->where('name', 'Móveis Serra Azul')->firstOrFail();
        $graoNobre = Supplier::query()->forCompany($company)->where('name', 'Torrefação Grão Nobre')->firstOrFail();
        $tender = Tender::query()->forCompany($company)->where('number', 'PE 201/2026')->firstOrFail();
        $item = TenderItem::query()->forCompany($company)->where('tender_id', $tender->getKey())->where('number', 1)->firstOrFail();
        $contact = fn (Supplier $s) => SupplierContact::query()->forCompany($company)->where('supplier_id', $s->getKey())->orderByDesc('is_primary')->firstOrFail();

        $this->quote($company, $user, 1, $chair, $serraAzul, $contact($serraAzul), 9, $item, '240', ['389.90', 20, '450.00', 4, 'proposta_serra_azul.pdf']);
        $this->quote($company, $user, 2, $coffee, $graoNobre, $contact($graoNobre), 3, null, '1500', null);
    }

    /**
     * @param  array{0: string, 1: int, 2: string, 3: int, 4: ?string}|null  $answer
     */
    private function quote(Company $company, User $user, int $number, Product $product, Supplier $supplier, SupplierContact $contact, int $daysAgo, ?TenderItem $item, string $quantity, ?array $answer, ?string $targetPrice = null): void
    {
        $today = CarbonImmutable::parse($company->today()->toDateString());
        $requested = $today->subDays($daysAgo);

        $quote = Quote::query()->forCompany($company)->where('number', $number)->first() ?? new Quote;
        $quote->fill([
            'requested_at' => $requested->toDateString(),
            'reference_quantity' => $quantity,
            'unit' => $item?->unit ?? $product->unit,
            'target_price' => $targetPrice,
            'target_lead_time_days' => $targetPrice !== null ? 10 : null,
        ]);
        $quote->forceFill([
            'company_id' => $company->getKey(),
            'number' => $number,
            'product_id' => $product->getKey(),
            'supplier_id' => $supplier->getKey(),
            'contact_id' => $contact->getKey(),
            'tender_item_id' => $item?->getKey(),
            'requested_by' => $user->getKey(),
            'status' => QuoteStatus::Awaiting,
        ]);

        if ($answer !== null) {
            [$price, $lead, $freight, $after, $pdf] = $answer;
            $answeredAt = $requested->addDays($after);
            $quote->fill(['price' => $price, 'lead_time_days' => $lead, 'freight' => $freight, 'tax_pct' => '12.00', 'answered_at' => $answeredAt->toDateString(), 'valid_until' => $answeredAt->addDays(30)->toDateString()]);
            $quote->forceFill(['status' => QuoteStatus::Answered, 'response_days' => $after, 'answered_by' => $user->getKey()]);

            if ($pdf !== null) {
                $disk = Storage::disk('local');
                $path = $quote->datasheet_path ?: $company->storagePath().'/quotes/'.Str::uuid().'.pdf';

                if (! $disk->exists($path)) {
                    $disk->put($path, DemoPdf::make($pdf));
                }

                $quote->forceFill(['datasheet_path' => $path, 'datasheet_original_name' => $pdf, 'datasheet_size' => (int) $disk->size($path)]);
            }
        }

        $quote->save();
    }
}

<?php

namespace Database\Seeders;

use App\Enums\TenderItemResult;
use App\Enums\TenderStatus;
use App\Models\CommitmentNote;
use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Tenders\TenderStatusResolver;
use App\Support\BrazilianNumber;
use App\Support\CompanyClock;
use App\Support\Money;
use App\Support\PostSale\AwardedTotal;
use App\Support\PostSale\CommitmentArithmetic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pós-venda de demonstração do M5a/M5b/A03a (chamado pelo DatabaseSeeder depois do TendersSeeder). Valores sempre pelas
 * classes puras (AwardedTotal/CommitmentArithmetic), nunca digitados. Sem auditoria (não é ação de usuário).
 *
 * Empresa A: preço adjudicado dos itens vencidos e, no PE 112/2026 (protótipo: Luva 600 × 46,00 e Álcool
 * 1.200 × 17,50), o empenho 2026NE000873 de 02/10/2026 = R$ 48.600,00; o PE 103 (nenhum vencido) segue bloqueado e o
 * PE 045 segue pendente (alimenta a tela de resultado). M6a: um empenho de hoje e uma entrega atrasada no PE 081. Empresa B: um edital com 1 item vencido e 1 empenho.
 * Idempotente por (edital, nº do item) e (edital, nº do empenho).
 */
class PostSaleSeeder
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
        $find = fn (string $number) => Tender::query()->forCompany($company)->where('number', $number)->firstOrFail();

        $pe112 = $find('PE 112/2026');
        $this->award($pe112, 1, '46,00');
        $this->award($pe112, 2, '17,50');
        // PE 081 (Câmara): único outro item vencido do seed.
        $this->award($find('PE 081/2026'), 1, '6,80');

        $this->note($pe112, '2026NE000873', '2026-10-02', [[1, '600', '46,00'], [2, '1200', '17,50']], $user);

        // M5b: compras do PE 112 (protótipo): Luva na Brilho Sul e Álcool na Limpamais, tributo estimado 8,5%.
        // As do PE 112 já foram entregues (M6a: não entram no cartão de entregas do painel).
        $this->purchase($pe112, 1, 'Brilho Sul Higiene', '2026-10-05', '29.50', '850.00', 10, $user, '2026-10-14');
        $this->purchase($pe112, 2, 'Limpamais Distribuidora', '2026-10-05', '11.25', '600.00', 7, $user, '2026-10-11');

        // A03a: nota fiscal do empenho do PE 112 com tributo real de 9,25% nos dois itens (margem tributada do protótipo).
        $this->invoice($pe112, '2026NE000873', 'NF-e 004512', '2026-10-20', '9.25', $user);

        // A03b: anexos de demonstração do PE 112 (PDF do empenho e XML da NF).
        $this->attachments($pe112, '2026NE000873');

        // M6a: painel da homologação com números de hoje (sempre relativos a hoje, no fuso da empresa): o PE 081 ganha um
        // empenho de hoje (cartão "Empenhos do mês") e uma compra com entrega atrasada há 3 dias (cartão e alerta de entregas).
        $today = $company->today();
        $pe081 = $find('PE 081/2026');
        $this->note($pe081, '2026NE000950', $today->toDateString(), [[1, '100', '6,80']], $user);
        $this->purchase($pe081, 1, 'Limpamais Distribuidora', $today->subDays(13)->toDateString(), '4.20', '120.00', 10, $user);
    }

    private function companyB(Company $company, User $user): void
    {
        $publicBody = PublicBody::query()->forCompany($company)->where('name', 'Secretaria Estadual de Educação do Vale Alto')->firstOrFail();
        $chair = Product::query()->forCompany($company)->where('name', 'Cadeira giratória com braços')->firstOrFail();

        $tender = Tender::query()->forCompany($company)->where('public_body_id', $publicBody->getKey())->where('number', 'PE 188/2026')->first() ?? new Tender;
        $tender->fill(['number' => 'PE 188/2026', 'uasg' => '330041', 'object' => 'Cadeiras para as secretarias', 'portal' => 'Compras públicas (eletrônico)', 'clarification' => null]);
        $tender->forceFill([
            'company_id' => $company->getKey(),
            'public_body_id' => $publicBody->getKey(),
            'session_at' => CompanyClock::toUtc($company->today()->subDays(40)->toDateString(), '10:00', $company),
            'created_by' => $tender->created_by ?? $user->getKey(),
        ]);
        $tender->status ??= TenderStatus::Scheduled;
        $tender->status_pending ??= false;
        $tender->save();

        $item = TenderItem::query()->forCompany($company)->where('tender_id', $tender->getKey())->where('number', 1)->first() ?? new TenderItem;
        $item->fill(['number' => 1, 'unit' => $chair->unit, 'quantity' => '100']);
        $item->forceFill([
            'company_id' => $company->getKey(), 'tender_id' => $tender->getKey(), 'product_id' => $chair->getKey(),
            'result' => TenderItemResult::Won, 'position' => 1,
            'result_informed_at' => $tender->session_at->addDays(2), 'result_informed_by' => $user->getKey(),
        ])->save();

        $this->award($tender, 1, '389,00');
        $this->note($tender, '2026NE000112', $company->today()->subDays(30)->toDateString(), [[1, '100', '389,00']], $user);

        $results = TenderItem::query()->forCompany($company)->where('tender_id', $tender->getKey())->pluck('result');
        $status = TenderStatusResolver::derive($results, $tender->sessionPassed(CarbonImmutable::now('UTC')));
        $tender->forceFill(['status' => $status, 'status_pending' => $status === TenderStatus::Pending])->save();
    }

    /**
     * Preço adjudicado do item vencido; o total vem de AwardedTotal (R1).
     */
    private function award(Tender $tender, int $number, string $unitPrice): void
    {
        $item = TenderItem::query()->forCompany($tender->company_id)->where('tender_id', $tender->getKey())->where('number', $number)->firstOrFail();
        $item->forceFill([
            'awarded_unit_price' => Money::fromCents((int) Money::scaled(BrazilianNumber::parse($unitPrice), 2)),
            'awarded_total' => Money::fromCents(AwardedTotal::cents(BrazilianNumber::parse($unitPrice), (string) $item->quantity)),
        ])->save();
    }

    /**
     * @param  list<array{0: int, 1: string, 2: string}>  $lines  nº do item, quantidade, valor unitário
     */
    private function note(Tender $tender, string $number, string $issuedAt, array $lines, User $user): void
    {
        $note = CommitmentNote::query()->forCompany($tender->company_id)->where('tender_id', $tender->getKey())->where('number', $number)->first() ?? new CommitmentNote;
        $cents = [];

        foreach ($lines as [, $quantity, $price]) {
            $cents[] = AwardedTotal::cents(BrazilianNumber::parse($price), BrazilianNumber::parse($quantity));
        }

        $note->fill(['number' => $number, 'issued_at' => $issuedAt]);
        $note->forceFill([
            'company_id' => $tender->company_id,
            'tender_id' => $tender->getKey(),
            'amount' => Money::fromCents(CommitmentArithmetic::noteAmount($cents)),
            'created_by' => $note->created_by ?? $user->getKey(),
            'updated_by' => $user->getKey(),
        ])->save();

        foreach ($lines as [$itemNumber, $quantity, $price]) {
            $item = TenderItem::query()->forCompany($tender->company_id)->where('tender_id', $tender->getKey())->where('number', $itemNumber)->firstOrFail();
            $line = CommitmentNoteItem::query()->forCompany($tender->company_id)->where('commitment_note_id', $note->getKey())->where('tender_item_id', $item->getKey())->first() ?? new CommitmentNoteItem;
            $line->forceFill([
                'company_id' => $tender->company_id,
                'commitment_note_id' => $note->getKey(),
                'tender_item_id' => $item->getKey(),
                'quantity' => Money::fromMilli((int) Money::quantityToMilli(BrazilianNumber::parse($quantity))),
                'unit_price' => Money::fromCents((int) Money::scaled(BrazilianNumber::parse($price), 2)),
            ])->save();
        }
    }

    /**
     * Compra do item de empenho do nº do item (idempotente por item de empenho). Margens nunca são gravadas.
     */
    private function purchase(Tender $tender, int $itemNumber, string $supplierName, string $purchasedAt, string $unitCost, string $freight, int $days, User $user, ?string $receivedAt = null): void
    {
        $item = TenderItem::query()->forCompany($tender->company_id)->where('tender_id', $tender->getKey())->where('number', $itemNumber)->firstOrFail();
        $line = CommitmentNoteItem::query()->forCompany($tender->company_id)->where('tender_item_id', $item->getKey())->firstOrFail();
        $supplier = Supplier::query()->forCompany($tender->company_id)->where('name', $supplierName)->firstOrFail();
        $purchase = Purchase::query()->forCompany($tender->company_id)->where('commitment_note_item_id', $line->getKey())->first() ?? new Purchase;

        $purchase->fill(['purchased_at' => $purchasedAt, 'unit_cost' => $unitCost, 'freight' => $freight, 'delivery_days' => $days, 'estimated_tax_pct' => '8.50']);
        $purchase->forceFill([
            'company_id' => $tender->company_id,
            'commitment_note_item_id' => $line->getKey(),
            'supplier_id' => $supplier->getKey(),
            'delivery_due_at' => CarbonImmutable::parse($purchasedAt)->addDays($days)->toDateString(),
            'received_at' => $receivedAt,
            'received_by' => $receivedAt === null ? null : $user->getKey(),
            'created_by' => $purchase->created_by ?? $user->getKey(),
            'updated_by' => $user->getKey(),
        ])->save();
    }

    /**
     * Nota fiscal do empenho (idempotente por empenho): valor da NF = soma dos itens e valor de cada item = R2; o mesmo
     * tributo real em todos os itens. Margem tributada nunca é gravada.
     */
    /**
     * A03b: grava o PDF do empenho e o XML da NF (arquivos mínimos, só para a demonstração), uma vez só.
     */
    private function attachments(Tender $tender, string $noteNumber): void
    {
        $company = Company::query()->findOrFail($tender->company_id);
        $disk = Storage::disk('local');
        $note = CommitmentNote::query()->forCompany($company)->where('tender_id', $tender->getKey())->where('number', $noteNumber)->firstOrFail();
        $invoice = Invoice::query()->forCompany($company)->where('commitment_note_id', $note->getKey())->firstOrFail();

        if (! $note->hasAttachment()) {
            $path = $company->storagePath().'/commitments/'.Str::uuid().'.pdf';
            $disk->put($path, DemoPdf::make('Nota de empenho '.$noteNumber));
            $note->forceFill(['attachment_path' => $path, 'attachment_original_name' => "Empenho-{$noteNumber}.pdf", 'attachment_size' => (int) $disk->size($path)])->save();
        }

        if (! $invoice->hasAttachment()) {
            $path = $company->storagePath().'/invoices/'.Str::uuid().'.xml';
            $disk->put($path, '<?xml version="1.0" encoding="UTF-8"?><nfeProc><NFe><infNFe><ide><nNF>004512</nNF></ide></infNFe></NFe></nfeProc>');
            $invoice->forceFill(['attachment_path' => $path, 'attachment_original_name' => 'NFe-004512.xml', 'attachment_size' => (int) $disk->size($path)])->save();
        }
    }

    private function invoice(Tender $tender, string $noteNumber, string $number, string $issuedAt, string $taxPct, User $user): void
    {
        $note = CommitmentNote::query()->forCompany($tender->company_id)->where('tender_id', $tender->getKey())->where('number', $noteNumber)->firstOrFail();
        $invoice = Invoice::query()->forCompany($tender->company_id)->where('commitment_note_id', $note->getKey())->first() ?? new Invoice;
        $invoice->fill(['number' => $number, 'issued_at' => $issuedAt, 'amount' => (string) $note->amount]);
        $invoice->forceFill([
            'company_id' => $tender->company_id,
            'commitment_note_id' => $note->getKey(),
            'created_by' => $invoice->created_by ?? $user->getKey(),
            'updated_by' => $user->getKey(),
        ])->save();

        foreach (CommitmentNoteItem::query()->forCompany($tender->company_id)->where('commitment_note_id', $note->getKey())->get() as $line) {
            $row = InvoiceItem::query()->forCompany($tender->company_id)->where('invoice_id', $invoice->getKey())->where('commitment_note_item_id', $line->getKey())->first() ?? new InvoiceItem;
            $row->forceFill([
                'company_id' => $tender->company_id,
                'invoice_id' => $invoice->getKey(),
                'commitment_note_item_id' => $line->getKey(),
                'amount' => Money::fromCents((int) $line->saleCents()),
                'tax_pct' => $taxPct,
            ])->save();
        }
    }
}

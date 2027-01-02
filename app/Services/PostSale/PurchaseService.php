<?php

namespace App\Services\PostSale;

use App\Models\CommitmentNoteItem;
use App\Models\Company;
use App\Models\PriceSimulation;
use App\Models\Purchase;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Money;
use App\Support\PostSale\ItemMarginInput;
use App\Support\PostSale\MarginCalculator;
use App\Support\PostSale\PostSaleException;
use App\Support\PostSale\PostSaleVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Compra de um item de empenho (M5b, plano 2.7). Em transação, com o item de empenho travado (1:1; a segunda
 * gravação edita). Fornecedor e orçamento são resolvidos por UUID no escopo da empresa; delivery_due_at é calculado
 * aqui; margens nunca são gravadas.
 */
class PurchaseService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Valores iniciais do formulário (texto pt-BR) e avisos: do orçamento escolhido (custo, prazo e frete rateado
     * pela quantidade do empenho, tudo editável) e, para quem vê a Calculadora, o tributo da simulação mais recente.
     *
     * @return array{values: array<string, string>, notices: list<string>, quote: ?Quote}
     */
    public function draft(CommitmentNoteItem $line, ?string $quoteUuid, PostSaleVisibility $see): array
    {
        $values = ['unit_cost' => '', 'freight' => '', 'delivery_days' => '', 'estimated_tax_pct' => ''];
        $notices = [];
        $quote = null;

        if ($see->quotes && $quoteUuid !== null) {
            $found = Quote::query()->with($see->suppliers ? ['supplier:id,uuid,name'] : [])->where('uuid', $quoteUuid)->first();
            $problem = $found === null ? 'not_found' : $this->quoteProblem($found, $line);

            if ($problem !== null) {
                $notices[] = __("post_sale.purchase.quote_{$problem}");
            } else {
                $quote = $found;
                $values['unit_cost'] = Money::input((string) $quote->price);
                $values['delivery_days'] = $quote->lead_time_days === null ? '' : (string) $quote->lead_time_days;

                if ($quote->freight !== null) {
                    $freight = $this->apportionedFreight($quote, $line);

                    if ($freight === null) {
                        // Rateio impossível (estouro ou quantidade de referência inválida): frete vazio, o usuário informa.
                        $notices[] = __('post_sale.purchase.freight_not_apportioned');
                    } else {
                        $values['freight'] = Money::input(Money::fromCents($freight));
                    }
                }
            }
        }

        if ($see->calculator) {
            $simulation = PriceSimulation::query()->where('tender_item_id', $line->tender_item_id)->orderByDesc('created_at')->orderByDesc('id')->first();

            if ($simulation !== null) {
                $values['estimated_tax_pct'] = Money::inputTrim((string) $simulation->tax_pct);
            }
        }

        // Sem simulação, sugere o tributo padrão da empresa dona do item (ADR-0013).
        if ($values['estimated_tax_pct'] === '') {
            $default = Company::query()->find($line->company_id)?->defaultTaxPct();

            if ($default !== null) {
                $values['estimated_tax_pct'] = Money::inputTrim($default);
            }
        }

        return ['values' => $values, 'notices' => $notices, 'quote' => $quote];
    }

    /**
     * Frete do orçamento rateado pela quantidade empenhada, em centavos: roundDiv(frete × q_empenho, q_referência).
     */
    public function apportionedFreight(Quote $quote, CommitmentNoteItem $line): ?int
    {
        $total = Money::toCents((string) $quote->freight);
        $reference = Money::quantityToMilli((string) $quote->reference_quantity);
        $quantity = Money::quantityToMilli((string) $line->quantity);

        if ($total === 0) {
            return 0;
        }

        if ($reference === null || $reference < 1 || $quantity === null) {
            return null;
        }

        // A multiplicação é protegida antes (ela estouraria para float); o frete rateado cabe em decimal(14,2) de entrada.
        if ($quantity > 0 && $total > intdiv(intdiv(PHP_INT_MAX, 2) - $reference, $quantity)) {
            return null;
        }

        $cents = Money::roundDiv($total * $quantity, $reference);

        return $cents > 9_999_999_999 ? null : $cents;
    }

    /**
     * @param  array{supplier?: ?string, quote?: ?string, purchased_at: string, unit_cost: string, freight: string, delivery_days: ?string, estimated_tax_pct: ?string}  $data  chave ausente = manter o valor gravado (supplier, quote)
     */
    public function save(CommitmentNoteItem $line, array $data, User $user): Purchase
    {
        try {
            return DB::transaction(fn () => $this->persist($line, $data, $user));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['purchased_at' => __('post_sale.purchase.already')]);
        }
    }

    public function delete(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase) {
            Purchase::query()->whereKey($purchase->getKey())->lockForUpdate()->first();
            $purchase->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persist(CommitmentNoteItem $line, array $data, User $user): Purchase
    {
        // Trava a linha do empenho: duas gravações simultâneas viram uma criação e uma edição.
        $line = CommitmentNoteItem::query()->with('tenderItem:id,product_id')->whereKey($line->getKey())->lockForUpdate()->firstOrFail();
        $purchase = Purchase::query()->where('commitment_note_item_id', $line->getKey())->first() ?? new Purchase;

        if (array_key_exists('supplier', $data)) {
            $supplier = Supplier::query()->where('uuid', (string) $data['supplier'])->first()
                ?? throw ValidationException::withMessages(['supplier' => __('post_sale.purchase.supplier_invalid')]);
            $purchase->supplier_id = $supplier->getKey();
        } elseif (! $purchase->exists) {
            throw ValidationException::withMessages(['supplier' => __('post_sale.purchase.supplier_invalid')]);
        }

        if (array_key_exists('quote', $data)) {
            $quote = null;

            if ($data['quote'] !== null && $data['quote'] !== '') {
                $quote = Quote::query()->where('uuid', (string) $data['quote'])->first();
                $problem = $quote === null ? 'not_found' : $this->quoteProblem($quote, $line);

                if ($problem !== null) {
                    throw ValidationException::withMessages(['quote' => __("post_sale.purchase.quote_{$problem}")]);
                }
            }

            $purchase->quote_id = $quote?->getKey();
        }

        // REV6-05: com orçamento escolhido, o fornecedor da compra é o do orçamento.
        $quoteRow = $purchase->quote_id === null ? null : Quote::query()->find($purchase->quote_id);

        if ($quoteRow !== null && (int) $quoteRow->supplier_id !== (int) $purchase->supplier_id) {
            throw ValidationException::withMessages(['supplier' => __('post_sale.purchase.supplier_not_quote')]);
        }

        $days = isset($data['delivery_days']) && $data['delivery_days'] !== '' ? (int) $data['delivery_days'] : null;
        $purchase->fill([
            'purchased_at' => $data['purchased_at'],
            'unit_cost' => $data['unit_cost'],
            'freight' => $data['freight'],
            'delivery_days' => $days,
            'estimated_tax_pct' => isset($data['estimated_tax_pct']) && $data['estimated_tax_pct'] !== '' ? $data['estimated_tax_pct'] : null,
        ]);
        $purchase->delivery_due_at = $days === null ? null : CarbonImmutable::parse((string) $data['purchased_at'])->addDays($days)->toDateString();

        // Estouro (R4–R8) é erro de validação na gravação, nunca "—".
        try {
            MarginCalculator::item(ItemMarginInput::fromStrings(
                (string) $line->unit_price, (string) $line->quantity, (string) $data['unit_cost'], (string) $data['freight'],
                $purchase->estimated_tax_pct === null ? null : (string) $purchase->estimated_tax_pct,
            ));
        } catch (PostSaleException) {
            throw ValidationException::withMessages(['unit_cost' => __('post_sale.validation.out_of_range')]);
        }

        $purchase->updated_by = $user->getKey();

        if (! $purchase->exists) {
            $purchase->forceFill(['commitment_note_item_id' => $line->getKey(), 'created_by' => $user->getKey()]);
        }

        $purchase->save();

        return $purchase;
    }

    /**
     * Recebimento (M6a): a data é hoje no fuso da empresa, não editável (D5). Auditoria sem valores; sem evento do
     * model (o Auditable registraria também os campos financeiros).
     */
    public function markReceived(Purchase $purchase, User $user): Purchase
    {
        // REV7-05: idempotente (tela velha, duplo envio): mantém a data real e não repete a auditoria.
        if ($purchase->received_at !== null) {
            return $purchase;
        }

        $purchase->received_at = $user->company->today()->toDateString();
        $purchase->received_by = $user->getKey();
        $purchase->saveQuietly();
        $this->audit->log('purchases.received', $purchase, ['received_at' => $purchase->received_at->toDateString()]);

        return $purchase;
    }

    public function unmarkReceived(Purchase $purchase): Purchase
    {
        if ($purchase->received_at === null) {
            return $purchase;
        }

        $purchase->received_at = null;
        $purchase->received_by = null;
        $purchase->saveQuietly();
        $this->audit->log('purchases.unreceived', $purchase);

        return $purchase;
    }

    /**
     * Orçamento respondido e do mesmo produto do item (senão o motivo, para a mensagem).
     */
    private function quoteProblem(Quote $quote, CommitmentNoteItem $line): ?string
    {
        if (! $quote->isAnswered()) {
            return 'awaiting';
        }

        return $quote->product_id === $line->tenderItem->product_id ? null : 'other_product';
    }
}

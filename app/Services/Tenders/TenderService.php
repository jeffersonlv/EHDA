<?php

namespace App\Services\Tenders;

use App\Enums\TenderStatus;
use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\DeletionGuard;
use App\Services\Documents\DocumentStorage;
use App\Services\PublicNotices\PublicNoticeImport;
use App\Services\Trash\TrashService;
use App\Support\DecimalQuantity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grava edital + itens numa transação e recalcula o status (plano 2.7, D4).
 *
 * Itens sincronizados por UUID (padrão dos contatos do M1): com uuid → atualiza (item
 * DESTE edital); sem uuid → cria; ausente → apaga. Item com resultado informado (M5) não
 * sai nem muda produto/quantidade/unidade. Produtos e órgão resolvidos por UUID na empresa.
 */
class TenderService
{
    private const NUMBER_SHIFT = 10000;

    public function __construct(
        private readonly TenderStatusUpdater $status,
        private readonly DeletionGuard $guard,
        private readonly DocumentStorage $storage,
    ) {}

    /**
     * @param  array{public_body: string, number: string, uasg: string, object: ?string, portal: ?string, clarification: ?string, session_at: CarbonImmutable, items: list<array<string, mixed>>}  $data
     */
    public function save(Tender $tender, array $data, User $user): Tender
    {
        return DB::transaction(function () use ($tender, $data, $user) {
            if ($tender->exists) {
                $tender->newQuery()->whereKey($tender->getKey())->lockForUpdate()->first();
            }

            $publicBody = PublicBody::query()->where('uuid', $data['public_body'])->first()
                ?? throw ValidationException::withMessages(['public_body' => __('validation.exists', ['attribute' => __('validation.attributes.public_body')])]);

            $tender->fill([
                'number' => $data['number'],
                'uasg' => $data['uasg'],
                'object' => $data['object'] ?? null,
                'portal' => $data['portal'] ?? null,
                'clarification' => $data['clarification'] ?? null,
            ]);
            $tender->public_body_id = $publicBody->getKey();
            $tender->session_at = $data['session_at'];

            if (! $tender->exists && ! empty($data['pncp_control_number'])) {
                app(PublicNoticeImport::class)->ensureNoticeExists($user->company, (string) $data['pncp_control_number']);
                $tender->pncp_control_number = (string) $data['pncp_control_number'];
            }

            if (! $tender->exists) {
                $tender->forceFill([
                    'created_by' => $user->getKey(),
                    'status' => TenderStatus::Scheduled,
                    'status_pending' => false,
                ]);
            }

            $tender->save();

            $this->syncItems($tender, $data['items']);

            $this->status->refresh($tender, CarbonImmutable::now('UTC'), 'user');

            return $tender;
        });
    }

    /**
     * Exclusão segura (2.8): sem resultado informado. Apaga documentos específicos (linhas
     * na transação, arquivos depois do commit); itens e vínculos com gerais saem pela FK
     * (cascade); os documentos gerais ficam intactos.
     */
    public function delete(Tender $tender): void
    {
        $paths = [];

        $this->guard->delete($tender, beforeDelete: function (Tender $tender) use (&$paths) {
            app(TrashService::class)->clearTrashedQuotes('tender_item_id', TenderItem::query()->where('tender_id', $tender->getKey())->pluck('id')->all());
            foreach (Document::query()->where('tender_id', $tender->getKey())->get() as $document) {
                $paths[] = $document->path;
                $document->forceDelete(); // documento específico do edital: sem desfazer
            }
        });

        $this->storage->forget($paths);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function syncItems(Tender $tender, array $rows): void
    {
        $rows = array_values($rows);
        // REV5-05: trava os itens (uma nota gravada em paralelo espera esta transação).
        $existing = TenderItem::query()->where('tender_id', $tender->getKey())->lockForUpdate()->get()->keyBy('uuid');
        $products = $this->products($rows);

        $kept = [];
        foreach ($rows as $index => $row) {
            if (! empty($row['uuid'])) {
                // Conferido de novo aqui (o Form Request já restringe ao edital).
                $kept[$index] = $existing->get($row['uuid'])
                    ?? throw ValidationException::withMessages(["items.{$index}.uuid" => __('validation.exists', ['attribute' => __('validation.attributes.item')])]);
            }
        }

        $keptIds = collect($kept)->map->getKey()->all();

        foreach ($existing as $item) {
            if (! in_array($item->getKey(), $keptIds, true)) {
                // M5 (2.9): item com linha de nota de empenho não sai (a FK restrict é a rede de segurança).
                if ($item->commitmentNoteItems()->exists()) {
                    throw ValidationException::withMessages(['items' => __('post_sale.validation.item_has_commitment_removed', ['number' => $item->number])]);
                }

                if ($item->isLocked()) {
                    throw ValidationException::withMessages(['items' => __('tenders.validation.locked_item_removed', ['number' => $item->number])]);
                }

                // M3 (P4): item com orçamento vinculado não sai.
                if ($item->quotes()->exists()) {
                    throw ValidationException::withMessages(['items' => __('quotes.validation.item_has_quotes_removed', ['number' => $item->number])]);
                }

                // M4 (P7): item com simulação salva não sai.
                if ($item->priceSimulations()->exists()) {
                    throw ValidationException::withMessages(['items' => __('price_simulations.validation.item_has_simulations_removed', ['number' => $item->number])]);
                }

                app(TrashService::class)->clearTrashedQuotes('tender_item_id', $item->getKey());
                $item->delete();
            }
        }

        // Números trocados entre itens existentes: afasta antes para não esbarrar no unique(tender_id, number).
        $renumbered = collect($kept)->filter(fn (TenderItem $item, int $index) => $item->number !== (int) $rows[$index]['number'])->map->getKey()->values()->all();
        if ($renumbered !== []) {
            TenderItem::query()->whereKey($renumbered)->update(['number' => DB::raw('number + '.self::NUMBER_SHIFT)]);
        }

        foreach ($rows as $index => $row) {
            $product = $products[$row['product']];
            $unit = trim((string) ($row['unit'] ?? '')) !== '' ? trim((string) $row['unit']) : (string) $product->unit;

            if ($unit === '') {
                throw ValidationException::withMessages(["items.{$index}.unit" => __('tenders.validation.unit_required')]);
            }

            $item = $kept[$index] ?? null;

            if ($item !== null && $item->isLocked() && $this->lockedFieldsChanged($item, $product, $unit, (string) $row['quantity'])) {
                throw ValidationException::withMessages(["items.{$index}.product" => __('tenders.validation.locked_item_changed', ['number' => $item->number])]);
            }

            // M3 (P4): com orçamento vinculado o produto não muda (quantidade e unidade podem).
            if ($item !== null && $item->product_id !== $product->getKey() && $item->quotes()->exists()) {
                throw ValidationException::withMessages(["items.{$index}.product" => __('quotes.validation.item_has_quotes_changed', ['number' => $item->number])]);
            }

            // M4 (P7): com simulação salva o produto não muda (quantidade, unidade e valor de referência podem).
            if ($item !== null && $item->product_id !== $product->getKey() && $item->priceSimulations()->exists()) {
                throw ValidationException::withMessages(["items.{$index}.product" => __('price_simulations.validation.item_has_simulations_changed', ['number' => $item->number])]);
            }

            if ($item === null) {
                $item = new TenderItem;
                $item->tender_id = $tender->getKey();
            }

            $item->fill(['number' => (int) $row['number'], 'unit' => $unit, 'quantity' => (string) $row['quantity']]);

            // M4 (P5): valor de referência unitário; enviado vazio limpa, ausente mantém (não é travado pelo resultado).
            if (array_key_exists('reference_price', $row)) {
                $item->reference_price = $row['reference_price'] !== null && $row['reference_price'] !== '' ? (string) $row['reference_price'] : null;
            }
            $item->product_id = $product->getKey();
            $item->save();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, Product>
     */
    private function products(array $rows): array
    {
        $uuids = array_values(array_unique(array_map(fn (array $row) => (string) $row['product'], $rows)));
        $products = Product::query()->whereIn('uuid', $uuids)->get(['id', 'uuid', 'unit'])->keyBy('uuid');

        if ($products->count() !== count($uuids)) {
            throw ValidationException::withMessages(['items' => __('validation.exists', ['attribute' => __('validation.attributes.product')])]);
        }

        return $products->all();
    }

    private function lockedFieldsChanged(TenderItem $item, Product $product, string $unit, string $quantity): bool
    {
        return $item->product_id !== $product->getKey()
            || $item->unit !== $unit
            || ! DecimalQuantity::equals((string) $item->quantity, $quantity);
    }
}

<?php

namespace App\Services\PostSale;

use App\Enums\TenderItemResult;
use App\Models\CommitmentNoteItem;
use App\Models\Tender;
use App\Models\TenderItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Tenders\TenderStatusUpdater;
use App\Support\Money;
use App\Support\PostSale\AwardedTotal;
use App\Support\PostSale\PostSaleException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Informar resultado por item (M5a, ADR-0010, plano 2.6). Em transação, com as linhas dos itens do edital
 * travadas (lockForUpdate). O servidor decide tudo: total adjudicado (R1), posição padrão, campos que não se
 * aplicam são zerados e o status do edital é recalculado pelo TenderStatusUpdater (nunca gravado à mão).
 * Os eventos de model dos itens ficam mudos: um único "tenders.results_informed" por salvamento (D10).
 */
class TenderResultService
{
    public function __construct(
        private readonly TenderStatusUpdater $status,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows  uuid, result, position, awarded_unit_price (texto com ponto decimal)
     * @return int quantidade de itens alterados
     */
    public function inform(Tender $tender, array $rows, User $user, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('UTC');

        // P2: só depois da sessão.
        if (! $tender->sessionPassed($now)) {
            throw ValidationException::withMessages(['items' => __('post_sale.result.session_not_yet')]);
        }

        return DB::transaction(function () use ($tender, $rows, $user, $now) {
            $items = TenderItem::query()->where('tender_id', $tender->getKey())->orderBy('number')->lockForUpdate()->get()->keyBy('uuid');
            $withCommitment = $this->itemIdsWithCommitment($items->pluck('id')->all());
            $changes = [];
            $seen = [];

            foreach (array_values($rows) as $index => $row) {
                $uuid = (string) ($row['uuid'] ?? '');
                $item = $items->get($uuid)
                    ?? throw ValidationException::withMessages(["items.{$index}.uuid" => __('validation.exists', ['attribute' => __('validation.attributes.item')])]);

                if (isset($seen[$uuid])) {
                    throw ValidationException::withMessages(["items.{$index}.uuid" => __('post_sale.result.duplicate_item')]);
                }
                $seen[$uuid] = true;

                $result = TenderItemResult::from((string) $row['result']);
                [$position, $price, $total] = $this->values($item, $result, $row, $index);

                if ($item->isWon() && $result !== TenderItemResult::Won && isset($withCommitment[$item->getKey()])) {
                    throw ValidationException::withMessages(["items.{$index}.result" => __('post_sale.result.has_commitment', ['number' => $item->number])]);
                }

                $before = $this->snapshot($item);
                $item->result = $result;
                $item->position = $position;
                $item->awarded_unit_price = $price;
                $item->awarded_total = $total;

                if ($this->snapshot($item) === $before) {
                    continue;
                }

                // REV5-04: quando e por quem informou só mudam se o resultado mudou (não por posição ou preço).
                if ($before['result'] !== $result->value) {
                    $item->result_informed_at = $result === TenderItemResult::Pending ? null : $now;
                    $item->result_informed_by = $result === TenderItemResult::Pending ? null : $user->getKey();
                }
                $changes[] = ['item' => $item, 'from' => $before['result'], 'to' => $this->snapshot($item)];
            }

            if ($changes === []) {
                return 0;
            }

            AuditLogger::withoutModelEvents(function () use ($changes) {
                foreach ($changes as $change) {
                    $change['item']->save();
                }
            });

            $this->audit->log('tenders.results_informed', $tender, [
                'trigger' => 'user',
                'items' => array_map(fn (array $c) => [
                    'number' => $c['item']->number,
                    'from' => $c['from'],
                    'to' => $c['to']['result'],
                    'position' => $c['to']['position'],
                    'awarded_unit_price' => $c['to']['price'],
                ], $changes),
            ]);

            $this->status->refresh($tender, $now, 'user');

            return count($changes);
        });
    }

    /**
     * Regra 3 do plano: só o que se aplica ao resultado fica; o resto é zerado (o cliente não decide).
     *
     * @param  array<string, mixed>  $row
     * @return array{0: ?int, 1: ?string, 2: ?string} posição, preço unitário e total adjudicado (decimais do banco)
     */
    private function values(TenderItem $item, TenderItemResult $result, array $row, int $index): array
    {
        $position = isset($row['position']) && $row['position'] !== '' ? (int) $row['position'] : null;

        return match ($result) {
            TenderItemResult::Won => $this->won($item, $row, $position, $index),
            TenderItemResult::Lost => [$position, null, null],
            default => [null, null, null],
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: int, 1: string, 2: string}
     */
    private function won(TenderItem $item, array $row, ?int $position, int $index): array
    {
        $price = (string) ($row['awarded_unit_price'] ?? '');

        try {
            $totalCents = AwardedTotal::cents($price, (string) $item->quantity);
        } catch (PostSaleException $e) {
            throw ValidationException::withMessages(["items.{$index}.awarded_unit_price" => match ($e->reason) {
                PostSaleException::OUT_OF_RANGE => __('post_sale.validation.out_of_range'),
                PostSaleException::ZERO_VALUE => __('post_sale.validation.zero_value'),
                default => __('post_sale.validation.price_invalid'),
            }]);
        }

        return [$position ?? 1, Money::fromCents((int) Money::scaled(Money::parse($price), 2)), Money::fromCents($totalCents)];
    }

    /**
     * @return array{result: string, position: ?int, price: ?string, total: ?string}
     */
    private function snapshot(TenderItem $item): array
    {
        return [
            'result' => ($item->result ?? TenderItemResult::Pending)->value,
            'position' => $item->position,
            'price' => $item->awarded_unit_price === null ? null : (string) $item->awarded_unit_price,
            'total' => $item->awarded_total === null ? null : (string) $item->awarded_total,
        ];
    }

    /**
     * @param  list<int>  $itemIds
     * @return array<int, true>
     */
    private function itemIdsWithCommitment(array $itemIds): array
    {
        return CommitmentNoteItem::query()->whereIn('tender_item_id', $itemIds)->pluck('tender_item_id')->flip()->map(fn () => true)->all();
    }
}

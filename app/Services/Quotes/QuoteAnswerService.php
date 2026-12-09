<?php

namespace App\Services\Quotes;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Services\Documents\DocumentStorage;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Devolutiva do fornecedor e exclusão do orçamento (M3, plano 2.3). O PDF passa pelo
 * DocumentStorage (pasta quotes/, cota única da empresa, createWithQuota); o arquivo antigo só
 * sai depois do commit e o novo é apagado se a transação falhar.
 */
class QuoteAnswerService
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AuditLogger $audit,
        private readonly DeletionGuard $guard,
    ) {}

    /**
     * @param  array<string, mixed>  $data  price, lead_time_days, freight, tax_pct, answered_at, valid_until
     */
    public function answer(Quote $quote, array $data, ?UploadedFile $file, bool $removeAttachment, User $user): void
    {
        $company = $user->company;
        $oldAttachment = null;
        $first = false;
        $newAttachment = null;

        $this->storage->createWithQuota($company, $file, function (?array $stored) use ($quote, $data, $removeAttachment, $user, &$oldAttachment, &$first, &$newAttachment) {
            $locked = Quote::query()->whereKey($quote->getKey())->lockForUpdate()->firstOrFail();
            $first = ! $locked->isAnswered();
            $oldAttachment = $locked->hasAttachment()
                ? ['path' => $locked->datasheet_path, 'name' => $locked->datasheet_original_name, 'size' => (int) $locked->datasheet_size]
                : null;

            if ($stored !== null) {
                $this->storage->ensureQuota($user->company, $stored['size'], (int) ($oldAttachment['size'] ?? 0));
            }

            $answeredAt = CarbonImmutable::parse($data['answered_at']);

            $locked->fill([
                'price' => $data['price'],
                'lead_time_days' => $data['lead_time_days'],
                'freight' => $data['freight'] ?? null,
                'tax_pct' => $data['tax_pct'] ?? null,
                'answered_at' => $data['answered_at'],
                'valid_until' => $data['valid_until'] ?? null,
            ]);
            $locked->forceFill(['response_days' => (int) $locked->requested_at->diffInDays($answeredAt), 'status' => QuoteStatus::Answered]);

            if ($first) {
                $locked->forceFill(['answered_by' => $user->getKey()]);
            }

            if ($stored !== null) {
                $locked->forceFill([
                    'datasheet_path' => $stored['path'],
                    'datasheet_original_name' => $stored['original_name'],
                    'datasheet_size' => $stored['size'],
                ]);
                $newAttachment = $stored;
            } elseif ($removeAttachment && $oldAttachment !== null) {
                $locked->forceFill(['datasheet_path' => null, 'datasheet_original_name' => null, 'datasheet_size' => null]);
            }

            $locked->save();

            if ($oldAttachment !== null && ($stored !== null || $removeAttachment)) {
                DB::afterCommit(fn () => $this->storage->discard($oldAttachment['path']));
            }

            $quote->setRawAttributes($locked->getAttributes(), true);
        }, DocumentStorage::QUOTES, fn () => (int) Quote::query()->whereKey($quote->getKey())->value('datasheet_size'));

        if ($first) {
            $this->audit->log('quotes.answered', $quote, ['response_days' => $quote->response_days]);
        }

        if ($newAttachment !== null) {
            $this->audit->log($oldAttachment !== null ? 'quotes.attachment_replaced' : 'quotes.attachment_uploaded', $quote, [
                'original_name' => $newAttachment['original_name'],
                'size' => $newAttachment['size'],
            ]);
        } elseif ($removeAttachment && $oldAttachment !== null) {
            $this->audit->log('quotes.attachment_removed', $quote, ['original_name' => $oldAttachment['name'], 'size' => $oldAttachment['size']]);
        }
    }

    /**
     * Exclusão segura: apaga a linha; o PDF sai depois do commit.
     */
    public function delete(Quote $quote): void
    {
        // Soft delete: o arquivo só sai do disco quando o desfazer expira (TrashService::purge).
        $this->guard->delete($quote);
    }
}

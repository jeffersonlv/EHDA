<?php

namespace App\Services\PostSale;

use App\Models\CommitmentNote;
use App\Models\Invoice;
use App\Rules\AttachmentFile;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Anexo único da nota de empenho (PDF) e da nota fiscal (PDF ou XML) — A03b, P13. Tudo passa pelo DocumentStorage
 * (createWithQuota: cota única da empresa conferida com a empresa travada, nome UUID, disco privado). Trocar grava o novo
 * e só apaga o antigo depois do commit; falha na transação apaga o novo. Auditoria sem caminho interno.
 */
class AttachmentService
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function save(CommitmentNote|Invoice $record, UploadedFile $file): void
    {
        $company = $record->company()->firstOrFail();
        $invoice = $record instanceof Invoice;
        $extension = $invoice ? (AttachmentFile::detect($file) ?? 'pdf') : 'pdf';
        $old = null;
        $new = null;

        $this->storage->createWithQuota($company, $file, function (array $stored) use ($record, $company, &$old, &$new) {
            $locked = $record::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $old = $this->current($locked);
            $this->storage->ensureQuota($company, $stored['size'], (int) ($old['size'] ?? 0));

            $locked->forceFill([
                'attachment_path' => $stored['path'],
                'attachment_original_name' => $stored['original_name'],
                'attachment_size' => $stored['size'],
            ])->save();
            $new = $stored;

            if ($old !== null) {
                DB::afterCommit(fn () => $this->storage->discard($old['path']));
            }

            $record->setRawAttributes($locked->getAttributes(), true);
        }, $this->folder($record), fn () => (int) $record::query()->whereKey($record->getKey())->value('attachment_size'), $extension);

        $this->audit->log($this->action($record, $old !== null ? 'attachment_replaced' : 'attachment_uploaded'), $record, [
            'original_name' => $new['original_name'],
            'size' => $new['size'],
        ]);
    }

    public function remove(CommitmentNote|Invoice $record): void
    {
        $old = DB::transaction(function () use ($record) {
            $locked = $record::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $old = $this->current($locked);

            if ($old !== null) {
                $locked->forceFill(['attachment_path' => null, 'attachment_original_name' => null, 'attachment_size' => null])->save();
                DB::afterCommit(fn () => $this->storage->discard($old['path']));
                $record->setRawAttributes($locked->getAttributes(), true);
            }

            return $old;
        });

        if ($old !== null) {
            $this->audit->log($this->action($record, 'attachment_removed'), $record, ['original_name' => $old['name'], 'size' => $old['size']]);
        }
    }

    public function download(CommitmentNote|Invoice $record): StreamedResponse
    {
        if (! $record->hasAttachment()) {
            throw new NotFoundHttpException;
        }

        $response = $this->storage->downloadFile((string) $record->attachment_path, (string) $record->attachment_original_name, $record->company()->firstOrFail(), $this->folder($record));

        $this->audit->log($this->action($record, 'attachment_downloaded'), $record);

        return $response;
    }

    /**
     * Apaga o arquivo de um registro que está sendo excluído (sempre depois do commit).
     */
    public function discardOf(?string $path): void
    {
        $this->storage->discard($path);
    }

    /**
     * @return array{path: string, name: string, size: int}|null
     */
    private function current(CommitmentNote|Invoice $record): ?array
    {
        return $record->hasAttachment()
            ? ['path' => (string) $record->attachment_path, 'name' => (string) $record->attachment_original_name, 'size' => (int) $record->attachment_size]
            : null;
    }

    private function folder(CommitmentNote|Invoice $record): string
    {
        return $record instanceof Invoice ? DocumentStorage::INVOICES : DocumentStorage::COMMITMENTS;
    }

    private function action(CommitmentNote|Invoice $record, string $event): string
    {
        return ($record instanceof Invoice ? 'invoices.' : 'commitment_notes.').$event;
    }
}

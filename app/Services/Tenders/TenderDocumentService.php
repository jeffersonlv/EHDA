<?php

namespace App\Services\Tenders;

use App\Models\Document;
use App\Models\Tender;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Services\Documents\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Documentos do edital (ADR-0006, D5): específicos (documents.tender_id, arquivo pelo
 * DocumentStorage) e gerais anexados (pivot document_tender, mesma empresa).
 * Ações de documento específico auditadas como documents.* com meta.tender (UUID).
 */
class TenderDocumentService
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly DeletionGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{type: string, name: ?string, valid_until: ?string}  $data
     */
    public function upload(Tender $tender, UploadedFile $file, array $data): Document
    {
        $company = $tender->company()->firstOrFail();

        // Cota da empresa com trava (SEC1-02, S-01): específicos contam como os gerais.
        $document = $this->storage->createWithQuota($company, $file, function (array $stored) use ($tender, $data) {
            $name = trim((string) ($data['name'] ?? ''));

            if ($name === '') {
                $name = (string) preg_replace('/\.pdf$/i', '', $stored['original_name']);
            }

            $document = new Document(['type' => $data['type'], 'name' => mb_substr($name, 0, 190), 'valid_until' => $data['valid_until'] ?? null]);
            $document->forceFill($stored + ['tender_id' => $tender->getKey()]);

            AuditLogger::withoutModelEvents(fn () => $document->save());

            return $document;
        });

        $this->audit->log('documents.created', $document, [
            'attributes' => [
                'type' => $document->type->value,
                'name' => $document->name,
                'valid_until' => $document->valid_until?->format('Y-m-d'),
                'original_name' => $document->original_name,
                'size' => $document->size,
            ],
            'tender' => $tender->uuid,
        ]);

        return $document;
    }

    /**
     * Anexa documentos GERAIS da empresa (escopo global) sem duplicar.
     *
     * @param  list<string>  $uuids
     */
    public function attach(Tender $tender, array $uuids): int
    {
        $uuids = array_values(array_unique($uuids));
        $documents = Document::query()->general()->whereIn('uuid', $uuids)->get(['id', 'uuid', 'company_id']);

        if ($documents->count() !== count($uuids) || $documents->contains(fn (Document $d) => (int) $d->company_id !== (int) $tender->company_id)) {
            throw ValidationException::withMessages(['document_uuids' => __('validation.exists', ['attribute' => __('validation.attributes.document_uuids')])]);
        }

        $result = $tender->generalDocuments()->syncWithoutDetaching(
            $documents->mapWithKeys(fn (Document $d) => [$d->getKey() => ['company_id' => $tender->company_id]])->all(),
        );

        if ($result['attached'] !== []) {
            $this->audit->log('tenders.documents_attached', $tender, [
                'documents' => $documents->whereIn('id', $result['attached'])->pluck('uuid')->values()->all(),
                'names' => $documents->whereIn('id', $result['attached'])->pluck('name')->values()->all(),
            ]);
        }

        return count($result['attached']);
    }

    public function detach(Tender $tender, Document $document): void
    {
        if ($tender->generalDocuments()->detach($document->getKey()) > 0) {
            $this->audit->log('tenders.documents_detached', $tender, ['documents' => [$document->uuid], 'names' => [$document->name]]);
        }
    }

    /**
     * Linha na transação; arquivo depois do commit.
     */
    public function deleteSpecific(Tender $tender, Document $document): void
    {
        $path = $document->path;
        $name = $document->name;

        // Documento específico do edital: apaga de vez (sem desfazer), como antes do soft delete.
        AuditLogger::withoutModelEvents(fn () => $this->guard->delete($document, afterDelete: fn (Document $d) => $d->forceDelete()));

        $this->storage->forget([$path]);

        $this->audit->log('documents.deleted', $document, ['name' => $name, 'tender' => $tender->uuid]);
    }
}

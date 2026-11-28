<?php

namespace App\Services\Documents;

use App\Models\Company;
use App\Models\Document;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Único ponto que toca os arquivos de documentações (ADR-0003, ADR-0006).
 *
 * Arquivos no disco "local" (storage/app/private, serve=false) em
 * companies/{uuid da empresa}/documents/{uuid4}.pdf — o nome enviado pelo cliente
 * nunca vira caminho; só é guardado saneado para exibição e para o nome do download.
 */
class DocumentStorage
{
    private const DISK = 'local';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DeletionGuard $guard,
    ) {}

    /**
     * @param  array{type: string, name: string, valid_until: ?string}  $data
     */
    public function create(Company $company, array $data, UploadedFile $file): Document
    {
        $stored = $this->store($file, $company);

        try {
            return DB::transaction(function () use ($data, $stored) {
                $document = new Document($data);
                $document->forceFill($stored);
                $document->save();

                return $document;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($stored['path']);

            throw $e;
        }
    }

    /**
     * Grava o PDF com nome UUID na pasta da empresa.
     *
     * @return array{path: string, original_name: string, size: int}
     */
    public function store(UploadedFile $file, Company $company): array
    {
        $directory = $this->directory($company);
        $name = Str::uuid().'.pdf';

        Storage::disk(self::DISK)->putFileAs($directory, $file, $name);

        return [
            'path' => $directory.$name,
            'original_name' => self::sanitizeName($file->getClientOriginalName()),
            'size' => (int) $file->getSize(),
        ];
    }

    /**
     * Troca o arquivo: grava o novo, atualiza a linha em transação e só depois do commit
     * apaga o antigo; se a transação falhar, apaga o novo.
     */
    public function replace(Document $document, UploadedFile $file): void
    {
        $company = $document->company()->firstOrFail();
        $old = ['path' => $document->path, 'original_name' => $document->original_name, 'size' => $document->size];
        $stored = $this->store($file, $company);

        try {
            DB::transaction(function () use ($document, $stored) {
                $document->forceFill($stored)->save();
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($stored['path']);

            throw $e;
        }

        Storage::disk(self::DISK)->delete($old['path']);

        $this->audit->log('documents.file_replaced', $document, [
            'old' => ['original_name' => $old['original_name'], 'size' => $old['size']],
            'new' => ['original_name' => $stored['original_name'], 'size' => $stored['size']],
        ]);
    }

    /**
     * Exclusão segura; o arquivo sai depois do commit.
     */
    public function delete(Document $document): void
    {
        $path = $document->path;

        $this->guard->delete($document);

        Storage::disk(self::DISK)->delete($path);
    }

    public function download(Document $document): StreamedResponse
    {
        $company = $document->company()->firstOrFail();
        $path = (string) $document->path;
        $disk = Storage::disk(self::DISK);

        if (! $this->insideCompanyFolder($path, $company) || ! $disk->exists($path)) {
            throw new NotFoundHttpException;
        }

        $this->audit->log('documents.downloaded', $document);

        $response = $disk->download($path, $document->original_name, [
            'Content-Type' => 'application/pdf',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * Confere que o caminho gravado é um PDF direto na pasta da empresa do documento
     * (defesa contra linha adulterada: outra empresa, "..", subpastas).
     */
    public function insideCompanyFolder(string $path, Company $company): bool
    {
        $prefix = $this->directory($company);

        return str_starts_with($path, $prefix)
            && preg_match('/^[0-9a-f-]{36}\.pdf$/', substr($path, strlen($prefix))) === 1;
    }

    /**
     * Nome para exibição/download: só o nome-base, sem caracteres de controle, até 190
     * caracteres e terminando em ".pdf".
     */
    public static function sanitizeName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $name);
        $name = trim(str_replace(['/', '"'], '', $name), " .\t");

        if (! str_ends_with(mb_strtolower($name), '.pdf')) {
            $name .= '.pdf';
        }

        if ($name === '.pdf') {
            $name = 'documento.pdf';
        }

        if (mb_strlen($name) > 190) {
            $name = mb_substr($name, 0, 186).'.pdf';
        }

        return $name;
    }

    private function directory(Company $company): string
    {
        return $company->storagePath().'/documents/';
    }
}

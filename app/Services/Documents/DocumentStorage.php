<?php

namespace App\Services\Documents;

use App\Models\CommitmentNote;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Quote;
use App\Models\SupplierCatalogItem;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Services\Plans\PlanService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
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

    public const DOCUMENTS = 'documents';

    public const QUOTES = 'quotes';

    /** A03b: anexos do pós-venda (PDF do empenho; PDF ou XML da nota fiscal). */
    public const COMMITMENTS = 'commitments';

    public const INVOICES = 'invoices';

    /** Catálogo do fornecedor: PDF, imagens, TXT e Office (validados por conteúdo em App\Rules\CatalogFile). */
    public const CATALOG = 'supplier-catalog';

    /**
     * Extensões aceitas em cada pasta (o nome gravado é sempre {uuid}.{extensão}).
     */
    private const EXTENSIONS = [
        self::DOCUMENTS => ['pdf'],
        self::QUOTES => ['pdf'],
        self::COMMITMENTS => ['pdf'],
        self::INVOICES => ['pdf', 'xml'],
        self::CATALOG => ['pdf', 'png', 'jpg', 'txt', 'doc', 'docx', 'xls', 'xlsx'],
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DeletionGuard $guard,
    ) {}

    /**
     * @param  array{type: string, name: string, valid_until: ?string}  $data
     */
    public function create(Company $company, array $data, UploadedFile $file): Document
    {
        return $this->createWithQuota($company, $file, function (?array $stored) use ($data) {
            $document = new Document($data);
            $document->forceFill($stored);
            $document->save();

            return $document;
        });
    }

    /**
     * Grava o PDF e cria/atualiza a linha com a cota conferida dentro da transação, com a empresa
     * travada (SEC1-02, S-01). Vale para documentos gerais (M1), específicos de edital (M2) e PDFs
     * de orçamento (M3, $folder = 'quotes'; a cota é uma só por empresa). $persist recebe o que
     * store() devolveu (null se não veio arquivo), roda dentro da transação e devolve o resultado;
     * se a transação falhar, o arquivo novo é apagado. Quem troca um arquivo chama ensureQuota()
     * dentro do $persist com o tamanho liberado, já com a linha travada; $freedBytes devolve o tamanho
     * do arquivo que será substituído (a troca que cabe só porque o antigo sai não é recusada).
     *
     * @template T
     *
     * @param  callable(?array{path: string, original_name: string, size: int}): T  $persist
     * @return T
     */
    public function createWithQuota(Company $company, ?UploadedFile $file, callable $persist, string $folder = self::DOCUMENTS, ?callable $freedBytes = null, string $extension = 'pdf')
    {
        $stored = null;

        if ($file !== null) {
            // Conferência rápida antes de gravar o arquivo; a que vale é a de dentro da transação (S-01).
            $this->ensureQuota($company, (int) $file->getSize(), $freedBytes === null ? 0 : (int) $freedBytes());
            $stored = $this->store($file, $company, $folder, $extension);
        }

        try {
            return DB::transaction(function () use ($company, $stored, $persist, $freedBytes) {
                $this->lockCompany($company);

                if ($stored !== null) {
                    $this->ensureQuota($company, $stored['size'], $freedBytes === null ? 0 : (int) $freedBytes());
                }

                return $persist($stored);
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                Storage::disk(self::DISK)->delete($stored['path']);
            }

            throw $e;
        }
    }

    /**
     * Grava o arquivo com nome UUID na pasta da empresa ($extension já decidida pelo conteúdo, nunca pelo nome enviado).
     *
     * @return array{path: string, original_name: string, size: int}
     */
    public function store(UploadedFile $file, Company $company, string $folder = self::DOCUMENTS, string $extension = 'pdf'): array
    {
        $directory = $this->directory($company, $folder);

        if (! in_array($extension, self::EXTENSIONS[$folder] ?? [], true)) {
            throw new InvalidArgumentException("Extensão {$extension} não permitida na pasta {$folder}.");
        }

        $name = Str::uuid().'.'.$extension;

        Storage::disk(self::DISK)->putFileAs($directory, $file, $name);

        return [
            'path' => $directory.$name,
            'original_name' => self::sanitizeName($file->getClientOriginalName(), $extension),
            'size' => (int) $file->getSize(),
        ];
    }

    /**
     * Atualiza os dados e, se vier arquivo, troca o PDF — tudo numa transação com trava na
     * linha (SEC1-04, QA). O arquivo antigo só é apagado depois do commit (lido com a trava,
     * então substituições concorrentes não deixam órfãos); se a transação falhar, o novo é apagado.
     *
     * @param  array{type: string, name: string, valid_until: ?string}  $data
     */
    public function update(Document $document, array $data, ?UploadedFile $file = null): void
    {
        $company = $document->company()->firstOrFail();
        $stored = null;

        if ($file !== null) {
            // Conferência rápida; a definitiva é dentro da transação, com trava (S-01).
            $this->ensureQuota($company, (int) $file->getSize(), (int) $document->size);
            $stored = $this->store($file, $company);
        }

        try {
            $old = DB::transaction(function () use ($company, $document, $data, $stored) {
                if ($stored !== null) {
                    $this->lockCompany($company); // sempre empresa → documento, nesta ordem
                }

                $locked = Document::query()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();
                $old = ['path' => $locked->path, 'original_name' => $locked->original_name, 'size' => $locked->size];

                if ($stored !== null) {
                    $this->ensureQuota($company, $stored['size'], (int) $locked->size);
                }

                $document->fill($data);

                if ($stored !== null) {
                    $document->forceFill($stored);
                }

                $document->save();

                if ($stored !== null) {
                    DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($old['path']));
                }

                return $old;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                Storage::disk(self::DISK)->delete($stored['path']);
            }

            throw $e;
        }

        if ($stored !== null) {
            $this->audit->log('documents.file_replaced', $document, [
                'old' => ['original_name' => $old['original_name'], 'size' => $old['size']],
                'new' => ['original_name' => $stored['original_name'], 'size' => $stored['size']],
            ]);
        }
    }

    /**
     * Só troca o arquivo, mantendo os dados.
     */
    public function replace(Document $document, UploadedFile $file): void
    {
        $this->update($document, [], $file);
    }

    /**
     * Espaço usado pela empresa (documentos gerais, de editais, PDFs de orçamento e anexos do pós-venda), em bytes: cota única.
     */
    public function usedBytes(Company $company): int
    {
        return (int) Document::query()->forCompany($company)->sum('size')
            + (int) Quote::query()->forCompany($company)->sum('datasheet_size')
            + (int) CommitmentNote::query()->forCompany($company)->sum('attachment_size')
            + (int) Invoice::query()->forCompany($company)->sum('attachment_size')
            + (int) SupplierCatalogItem::query()->forCompany($company)->sum('size');
    }

    /**
     * Cota da empresa vem do plano (A04a, RA13). Sem assinatura = limites do legado (Diamond).
     */
    public function quotaBytes(Company $company): int
    {
        return app(PlanService::class)->features($company)->storageBytes();
    }

    /**
     * Cota por empresa (SEC1-02): recusa o envio que passaria do teto, com mensagem clara.
     * $freedBytes = tamanho do arquivo que será substituído. Para ser rígida, chame dentro de
     * uma transação depois de lockCompany() (S-01).
     */
    public function ensureQuota(Company $company, int $newBytes, int $freedBytes = 0): void
    {
        $features = app(PlanService::class)->features($company);

        // RA12: plano sem upload recusa todo envio; ler, baixar e excluir continuam.
        if (! $features->canUpload()) {
            throw ValidationException::withMessages(['file' => __('plans.upload_blocked')]);
        }

        // RA13/RA15: cota do plano, checada no serviço antes de gravar.
        $quota = $features->storageBytes();

        if ($this->usedBytes($company) - $freedBytes + $newBytes > $quota) {
            throw ValidationException::withMessages([
                'file' => __('documents.quota_exceeded', ['quota' => (int) ($quota / 1024 / 1024)]),
            ]);
        }
    }

    /**
     * Exclusão segura; o arquivo sai depois do commit.
     */
    public function delete(Document $document): void
    {
        // Soft delete: o arquivo só sai do disco quando o desfazer expira (TrashService::purge).
        $this->guard->delete($document);
    }

    /**
     * Apaga arquivos já desvinculados das linhas (M2: específicos de um edital excluído),
     * sempre depois do commit.
     *
     * @param  list<string>  $paths
     */
    public function forget(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }

    public function download(Document $document): StreamedResponse
    {
        $company = $document->company()->firstOrFail();
        $response = $this->downloadPdf((string) $document->path, $document->original_name, $company);

        $this->audit->log('documents.downloaded', $document);

        return $response;
    }

    /**
     * Download do PDF de uma pasta da empresa: sempre "attachment" (SEC1-05), application/pdf,
     * private, no-store. Caminho fora da pasta da empresa ou arquivo ausente → 404.
     */
    public function downloadPdf(string $path, string $name, Company $company, string $folder = self::DOCUMENTS): StreamedResponse
    {
        return $this->downloadFile($path, $name, $company, $folder);
    }

    /**
     * Mesmo download para PDF e XML (A03b): sempre "attachment", Content-Type pela extensão gravada (que o servidor
     * escolheu pelo conteúdo), private, no-store; o nosniff vem do SecurityHeaders.
     */
    public function downloadFile(string $path, string $name, Company $company, string $folder = self::DOCUMENTS): StreamedResponse
    {
        return $this->streamFile($path, $name, $company, $folder, inline: false);
    }

    /**
     * Abre no navegador (inline) um arquivo da pasta da empresa. Fora do PDF, a resposta vai com CSP "sandbox",
     * para que um arquivo de texto ou imagem nunca rode script na origem do sistema.
     */
    public function viewFile(string $path, string $name, Company $company, string $folder = self::DOCUMENTS): StreamedResponse
    {
        return $this->streamFile($path, $name, $company, $folder, inline: true);
    }

    private function streamFile(string $path, string $name, Company $company, string $folder, bool $inline): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);

        if (! $this->insideCompanyFolder($path, $company, $folder) || ! $disk->exists($path)) {
            throw new NotFoundHttpException;
        }

        $headers = ['Content-Type' => self::contentType($path)];

        if ($inline) {
            if (! str_ends_with($path, '.pdf')) {
                $headers['Content-Security-Policy'] = 'sandbox';
            }

            $response = $disk->response($path, $name, $headers, 'inline');
        } else {
            $response = $disk->download($path, $name, $headers);
        }

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * Content-Type pela extensão gravada (o servidor escolheu pelo conteúdo). Office e outros: octet-stream, sempre "attachment".
     */
    private static function contentType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'xml' => 'application/xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'txt' => 'text/plain; charset=UTF-8',
            default => 'application/octet-stream',
        };
    }

    /**
     * Apaga um arquivo (sempre depois do commit).
     */
    public function discard(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * Confere que o caminho gravado é um PDF direto na pasta da empresa do documento
     * (defesa contra linha adulterada: outra empresa, "..", subpastas).
     */
    public function insideCompanyFolder(string $path, Company $company, string $folder = self::DOCUMENTS): bool
    {
        $prefix = $this->directory($company, $folder);

        $extensions = implode('|', self::EXTENSIONS[$folder] ?? []);

        return str_starts_with($path, $prefix)
            && preg_match('/^[0-9a-f-]{36}\.('.$extensions.')$/', substr($path, strlen($prefix))) === 1;
    }

    /**
     * Nome para exibição/download: só o nome-base, sem caracteres de controle, até 190
     * caracteres e terminando na extensão ($extension, "pdf" por padrão).
     */
    public static function sanitizeName(string $name, string $extension = 'pdf'): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $name);
        $name = trim(str_replace(['/', '"'], '', $name), " .\t");

        $suffix = '.'.$extension;

        if (! str_ends_with(mb_strtolower($name), $suffix)) {
            $name .= $suffix;
        }

        if ($name === $suffix) {
            $name = 'documento'.$suffix;
        }

        if (mb_strlen($name) > 190) {
            $name = mb_substr($name, 0, 190 - strlen($suffix)).$suffix;
        }

        return $name;
    }

    /**
     * S-01: trava a linha da empresa para que envios simultâneos confiram a cota um de cada vez.
     */
    private function lockCompany(Company $company): void
    {
        Company::query()->whereKey($company->getKey())->lockForUpdate()->first();
    }

    private function directory(Company $company, string $folder = self::DOCUMENTS): string
    {
        if (! array_key_exists($folder, self::EXTENSIONS)) {
            throw new InvalidArgumentException("Pasta de arquivos desconhecida: {$folder}.");
        }

        return $company->storagePath().'/'.$folder.'/';
    }
}

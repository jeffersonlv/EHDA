<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item do catálogo do fornecedor: arquivo (kind = file, em companies/{uuid}/supplier-catalog/) ou link externo (kind = link).
 * path, original_name e size não são mass-assignable: só o DocumentStorage os grava (pelo SupplierCatalogService).
 */
class SupplierCatalogItem extends Model implements GuardsDeletion
{
    use Auditable, BelongsToCompany, HasPublicUuid;

    public const KIND_FILE = 'file';

    public const KIND_LINK = 'link';

    /** Extensões que o navegador exibe sem plugin. */
    public const PREVIEWABLE = ['pdf', 'png', 'jpg', 'txt'];

    /**
     * @var list<string>
     */
    protected $fillable = ['kind', 'name', 'description', 'url'];

    protected function casts(): array
    {
        return ['responsibility_accepted_at' => 'datetime'];
    }

    /**
     * O arquivo tem caminho interno; a auditoria registra só o que o usuário digitou.
     *
     * @var list<string>
     */
    protected array $auditIgnored = ['path', 'original_name', 'size'];

    /**
     * Abre no navegador só o que ele exibe sozinho (PDF, PNG, JPG, TXT). Office e outros: só download.
     */
    public function canPreview(): bool
    {
        return $this->isFile() && in_array(strtolower(pathinfo((string) $this->path, PATHINFO_EXTENSION)), self::PREVIEWABLE, true);
    }

    /**
     * Item do catálogo não bloqueia exclusão: pode ser removido a qualquer momento (sem desfazer).
     *
     * @return list<string>
     */
    public function deletionBlockers(): array
    {
        return [];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function isFile(): bool
    {
        return $this->kind === self::KIND_FILE;
    }

    /**
     * Nome para exibição: o nome digitado; senão o nome do arquivo ou o endereço do link.
     */
    public function displayName(): string
    {
        return $this->name ?: ($this->original_name ?? (string) $this->url);
    }

    /**
     * "inserido em 10/12/2026 — há 4 dias" (ou "hoje"), calculado no fuso da empresa. Só informativo.
     */
    public function addedLabel(Company $company): string
    {
        $timezone = $company->timezone();
        $addedOn = $this->created_at->timezone($timezone)->startOfDay();
        $days = (int) $addedOn->diffInDays(CarbonImmutable::now($timezone)->startOfDay(), true);

        return __('suppliers.catalog.added_at', [
            'date' => $this->created_at->timezone($timezone)->format(__('app.formats.date')),
            'ago' => $days === 0 ? __('suppliers.catalog.today') : trans_choice('suppliers.catalog.days_ago', $days, ['count' => $days]),
        ]);
    }
}

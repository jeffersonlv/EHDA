<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use App\Models\Contracts\GuardsDeletion;
use App\Support\Search;
use Carbon\CarbonImmutable;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Documentação (ADR-0006). tender_id nulo = documento geral (único caso no M1).
 *
 * path, original_name, size e tender_id não são mass-assignable: só o DocumentStorage os grava.
 * Situação calculada no fuso da empresa (D7), comparando datas "Y-m-d" em intervalos
 * semiabertos (funciona igual com DATE no MySQL e texto no SQLite).
 */
class Document extends Model implements GuardsDeletion
{
    /** @use HasFactory<DocumentFactory> */
    use Auditable, BelongsToCompany, HasFactory, HasPublicUuid;

    /**
     * @var list<string>
     */
    protected $fillable = ['type', 'name', 'valid_until'];

    /**
     * O arquivo tem auditoria própria (documents.file_replaced), sem caminho interno.
     *
     * @var list<string>
     */
    protected array $auditIgnored = ['path', 'original_name', 'size', 'tender_id'];

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'valid_until' => 'date',
            'size' => 'integer',
        ];
    }

    /**
     * {document} nas rotas do M1 resolve só documentos gerais (com o escopo da empresa).
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return static::query()->general()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    public function scopeGeneral(Builder $query): Builder
    {
        return $query->whereNull($this->qualifyColumn('tender_id'));
    }

    public function scopeExpired(Builder $query, Company $company): Builder
    {
        return $query->whereNotNull('valid_until')->where('valid_until', '<', $company->today()->toDateString());
    }

    public function scopeExpiring(Builder $query, Company $company): Builder
    {
        return $query->where('valid_until', '>=', $company->today()->toDateString())
            ->where('valid_until', '<', self::alertLimit($company));
    }

    public function scopeValid(Builder $query, Company $company): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', self::alertLimit($company)));
    }

    /**
     * Vencidos + vencendo (contador do menu e faixa da lista).
     */
    public function scopeNeedsAttention(Builder $query, Company $company): Builder
    {
        return $query->whereNotNull('valid_until')->where('valid_until', '<', self::alertLimit($company));
    }

    public function status(Company $company): DocumentStatus
    {
        if ($this->valid_until === null) {
            return DocumentStatus::Valid;
        }

        $today = $company->today();
        $until = CarbonImmutable::parse($this->valid_until->format('Y-m-d'), $company->timezone());

        if ($until->lt($today)) {
            return DocumentStatus::Expired;
        }

        return $until->lte($today->addDays($company->documentAlertDays())) ? DocumentStatus::Expiring : DocumentStatus::Valid;
    }

    /**
     * "Vencido", "Vence hoje", "Vence em N dias" ou "Válido".
     */
    public function statusLabel(Company $company): string
    {
        $status = $this->status($company);

        if ($status !== DocumentStatus::Expiring) {
            return $status->label();
        }

        $days = (int) $this->daysUntilExpiry($company);

        return $days === 0 ? __('documents.status.expires_today') : trans_choice('documents.status.expires_in', $days, ['days' => $days]);
    }

    /**
     * Dias até o vencimento (0 = vence hoje); null se indeterminada.
     */
    public function daysUntilExpiry(Company $company): ?int
    {
        if ($this->valid_until === null) {
            return null;
        }

        return (int) $company->today()->diffInDays(CarbonImmutable::parse($this->valid_until->format('Y-m-d'), $company->timezone()), false);
    }

    /**
     * Plano 2.9: bloqueio por vínculo com edital entra no M2. Permitido: linha e arquivo
     * (o arquivo é apagado depois do commit pelo DocumentStorage).
     */
    public function deletionBlockers(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilter(Builder $query, array $filters, Company $company): Builder
    {
        Search::apply($query, ['name', 'original_name'], $filters['q'] ?? null);

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        match ($filters['status'] ?? null) {
            DocumentStatus::Expired->value => $query->expired($company),
            DocumentStatus::Expiring->value => $query->expiring($company),
            DocumentStatus::Valid->value => $query->valid($company),
            default => null,
        };

        return $query;
    }

    /**
     * Primeiro dia que já não está no alerta: hoje + dias de alerta + 1.
     */
    private static function alertLimit(Company $company): string
    {
        return $company->today()->addDays($company->documentAlertDays() + 1)->toDateString();
    }
}

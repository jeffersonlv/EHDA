<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Models\Concerns\HasPublicUuid;
use App\Support\Cnpj;
use Carbon\CarbonImmutable;
use Database\Factories\CompanyFactory;
use DateTimeZone;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Empresa cliente do EHDA (tenant, ADR-0003). Não usa BelongsToCompany: é o próprio tenant.
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasPublicUuid;

    /**
     * Chaves de settings aceitas. document_alert_days (M1, ADR-0013) é lido desde o M1;
     * a tela que o edita e o tributo padrão chegam no M6.
     */
    public const SETTINGS_KEYS = ['timezone', 'document_alert_days', 'input_formatting', 'default_tax_pct'];

    /**
     * status e settings não são mass-assignable: só por métodos do servidor.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'legal_name',
        'cnpj',
    ];

    protected $attributes = [
        'status' => 'active',
    ];

    protected static function booted(): void
    {
        // D9/REV8-08: o CNPJ identifica o tenant e não muda depois de criado, por nenhum caminho.
        static::updating(function (Company $company) {
            if ($company->isDirty('cnpj')) {
                throw new InvalidArgumentException('O CNPJ da empresa não pode ser alterado.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'status' => CompanyStatus::class,
            'phone_is_whatsapp' => 'boolean',
        ];
    }

    /**
     * CNPJ gravado sem máscara e em maiúsculas.
     */
    protected function cnpj(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : Cnpj::normalize($value));
    }

    public function formattedCnpj(): string
    {
        return Cnpj::format($this->cnpj);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function roles(): HasMany
    {
        // Lido sem o escopo global de Role: quem chama já tem a empresa em mãos.
        return $this->hasMany(Role::class)->withoutGlobalScope('company');
    }

    public function isActive(): bool
    {
        return $this->status === CompanyStatus::Active;
    }

    public function timezone(): string
    {
        $timezone = $this->settings['timezone'] ?? null;

        return is_string($timezone) && in_array($timezone, DateTimeZone::listIdentifiers(), true)
            ? $timezone
            : (string) config('ehda.default_timezone');
    }

    /**
     * Dias antes do vencimento em que o documento passa a "vencendo" (ADR-0013, D6 do M1).
     */
    public function documentAlertDays(): int
    {
        $days = $this->settings['document_alert_days'] ?? null;

        return self::validAlertDays($days) ? (int) $days : (int) config('ehda.document_alert_days', 30);
    }

    /**
     * Tributo padrão da empresa, em porcentagem (ADR-0013). Usado como sugestão na compra
     * quando o item não tem simulação. Null = sem padrão.
     */
    public function defaultTaxPct(): ?string
    {
        $pct = $this->settings['default_tax_pct'] ?? null;

        return self::validTaxPct($pct) ? number_format((float) $pct, 2, '.', '') : null;
    }

    /**
     * Formatação de moeda e porcentagem nos campos de input (padrão: ligada).
     */
    public function inputFormattingEnabled(): bool
    {
        return ($this->settings['input_formatting'] ?? true) !== false;
    }

    /**
     * "Hoje" no fuso da empresa (D7 do M1), à meia-noite.
     */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }

    private static function validAlertDays(mixed $days): bool
    {
        return is_int($days) && $days >= 1 && $days <= 365;
    }

    private static function validTaxPct(mixed $pct): bool
    {
        return (is_int($pct) || is_float($pct) || (is_string($pct) && is_numeric($pct)))
            && (float) $pct >= 0 && (float) $pct <= 99.99;
    }

    /**
     * Atualiza só as chaves permitidas de settings.
     *
     * @param  array<string, mixed>  $values
     */
    public function updateSettings(array $values): void
    {
        $unknown = array_diff(array_keys($values), self::SETTINGS_KEYS);

        if ($unknown !== []) {
            throw new InvalidArgumentException('Chave de configuração não permitida: '.implode(', ', $unknown));
        }

        if (isset($values['timezone']) && ! in_array($values['timezone'], DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('Fuso horário inválido.');
        }

        if (array_key_exists('document_alert_days', $values) && ! self::validAlertDays($values['document_alert_days'])) {
            throw new InvalidArgumentException('Dias de alerta de documentos devem ser um inteiro de 1 a 365.');
        }

        if (array_key_exists('default_tax_pct', $values) && $values['default_tax_pct'] !== null && ! self::validTaxPct($values['default_tax_pct'])) {
            throw new InvalidArgumentException('O tributo padrão deve ser um número de 0 a 99,99.');
        }

        if (array_key_exists('input_formatting', $values) && ! is_bool($values['input_formatting'])) {
            throw new InvalidArgumentException('A formatação de campos deve ser verdadeira ou falsa.');
        }

        $this->settings = array_merge($this->settings ?? [], $values);
        $this->save();
    }

    /**
     * Pasta privada dos arquivos da empresa (ADR-0003): storage/app/private/companies/{uuid}.
     */
    public function storagePath(): string
    {
        return 'companies/'.$this->uuid;
    }
}

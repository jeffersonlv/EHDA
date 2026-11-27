<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Models\Concerns\HasPublicUuid;
use App\Support\Cnpj;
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
     * Chaves de settings aceitas no M0 (B3: tributo padrão e dias de alerta chegam no M6).
     */
    public const SETTINGS_KEYS = ['timezone'];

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

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'status' => CompanyStatus::class,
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

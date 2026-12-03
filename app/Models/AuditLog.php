<?php

namespace App\Models;

use App\Services\Support\Impersonation;
use App\Support\ActingCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Trilha de auditoria (OWASP A09). Nunca grave tokens, senhas ou e-mails em claro em meta
 * (use o AuditLogger, que remove chaves sensíveis).
 *
 * Não usa BelongsToCompany: é escrita pelo sistema; a leitura (admin da plataforma no M8,
 * admin da empresa no M6) define o próprio filtro (P12).
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public static function record(string $action, ?Model $subject = null, array $meta = [], ?User $user = null): self
    {
        $user ??= Auth::user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        // ADR-0016: manutenção pela plataforma e ações durante o acesso de suporte ficam marcadas no servidor.
        if (ActingCompany::viaPlatform($user)) {
            $meta['via'] = 'platform';
        }

        $impersonator = Impersonation::adminIdFor($user);

        if ($impersonator !== null) {
            $meta['impersonated_by'] = $impersonator;
        }

        return static::query()->create([
            'user_id' => $user?->getKey(),
            'company_id' => $subject instanceof Company
                ? $subject->getKey()
                : ($subject?->getAttribute('company_id') ?? $user?->company_id ?? ActingCompany::idFor($user)),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'meta' => $meta ?: null,
            'ip' => $request?->ip(),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

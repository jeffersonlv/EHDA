<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Assinatura de uma empresa (A04a). Histórico de linhas; o plano efetivo sai de PlanResolver.
 */
class Subscription extends Model
{
    use BelongsToCompany, HasPublicUuid;

    public const PLANS = ['silver', 'gold', 'diamond', 'ia'];

    public const STATUSES = ['trialing', 'scheduled', 'active', 'past_due', 'canceled'];

    public const SOURCES = ['stripe', 'manual'];

    public const CYCLES = ['monthly', 'quarterly', 'semiannual', 'annual'];

    public const BILLING_MODES = ['charge', 'exempt'];

    protected $fillable = [
        'plan',
        'status',
        'source',
        'trial_ends_on',
        'current_period_end',
        'past_due_since',
        'amount_cents',
        'billing_cycle',
        'currency',
        'billing_mode',
        'exempt_reason',
        'cancel_at_period_end',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_on' => 'date:Y-m-d',
            'current_period_end' => 'datetime',
            'past_due_since' => 'datetime',
            'cancel_at_period_end' => 'boolean',
        ];
    }

    /**
     * Assinaturas de UMA empresa, pelo id que quem chama já tem. Sem o escopo global de usuário: quando quem
     * age é o admin da plataforma (sem empresa), o escopo global zeraria a leitura e o plano sairia errado.
     */
    public static function ofCompany(Company $company): Builder
    {
        return static::query()->withoutGlobalScope('company')->where('company_id', $company->getKey());
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /** @return array{plan: string, status: string, source: string, trial_ends_on: ?string, current_period_end: ?string, past_due_since: ?string, cancel_at_period_end: bool} */
    public function toResolverRow(): array
    {
        return [
            'plan' => $this->plan,
            'status' => $this->status,
            'source' => $this->source,
            'trial_ends_on' => $this->trial_ends_on?->toDateString(),
            'current_period_end' => $this->current_period_end?->toIso8601String(),
            'past_due_since' => $this->past_due_since?->toIso8601String(),
            'cancel_at_period_end' => (bool) $this->cancel_at_period_end,
        ];
    }
}

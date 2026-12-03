<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\User;
use App\Support\ActingCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * Isolamento entre empresas (ADR-0003), espelho do BelongsToAccount do Photo Party.
 *
 * - Escopo global "company": com usuário autenticado de empresa, toda consulta é
 *   filtrada por company_id = empresa do usuário. Usuário autenticado sem empresa
 *   — inclusive o administrador da plataforma (D4) — não enxerga nada (nega por
 *   padrão). Telas de plataforma que precisarem de dados de empresa usam
 *   withoutGlobalScope('company') de forma explícita.
 * - Sem usuário autenticado (requisição anônima, fila, cron, comandos) também nega
 *   tudo (fail closed, SEC-03). Acessos legítimos sem login — jobs, comandos e as
 *   futuras URLs assinadas — usam o escopo local forCompany(), que só sem usuário
 *   troca o escopo global por um filtro explícito de empresa (D5, M-01).
 * - Na criação, company_id é preenchido com a empresa do usuário autenticado;
 *   outro valor lança LogicException. company_id nunca é mass-assignable.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $user = Auth::user();
            $companyId = $user instanceof User ? ActingCompany::idFor($user) : null;

            if ($companyId === null) {
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($builder->getModel()->qualifyColumn('company_id'), $companyId);
        });

        static::creating(function ($model) {
            $user = Auth::user();

            if (! $user instanceof User) {
                return;
            }

            if ($user->company_id === null) {
                if ($model->company_id === null) {
                    throw new LogicException('Registro de empresa sem empresa definida.');
                }

                // Manutenção pela plataforma (ADR-0016): só na empresa da URL.
                $acting = ActingCompany::idFor($user);

                if ($acting !== null && (int) $model->company_id !== $acting) {
                    throw new LogicException('Tentativa de gravar registro em outra empresa.');
                }

                return;
            }

            if ($model->company_id !== null && (int) $model->company_id !== (int) $user->company_id) {
                throw new LogicException('Tentativa de gravar registro em outra empresa.');
            }

            $model->company_id = $user->company_id;
        });
    }

    public function initializeBelongsToCompany(): void
    {
        // Defesa extra: mesmo que alguém adicione company_id ao $fillable, removemos aqui.
        $this->fillable = array_values(array_diff($this->fillable, ['company_id']));
    }

    /**
     * Filtro explícito por empresa para jobs, comandos e URLs assinadas.
     *
     * - Sem usuário autenticado: troca o escopo global "company" pelo filtro da empresa informada.
     * - Com usuário autenticado (M-01): o escopo global continua valendo e o filtro é somado.
     *   Logado na empresa A, forCompany(B) devolve vazio (fail closed); nunca amplia o acesso.
     */
    public function scopeForCompany(Builder $query, Company|int $company): Builder
    {
        $id = $company instanceof Company ? $company->getKey() : $company;

        if (! Auth::user() instanceof User) {
            $query->withoutGlobalScope('company');
        }

        return $query->where($this->qualifyColumn('company_id'), $id);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}

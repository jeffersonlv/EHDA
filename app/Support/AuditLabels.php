<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Rótulos pt_BR da aba "Logs" (Configurações). Ações conhecidas vêm de lang/pt_BR/settings.php
 * (chave com "." trocado por "_"); ações de CRUD automático ("{tabela}.{evento}") são montadas
 * a partir das tabelas e dos eventos. Sem tradução, mostra o código bruto da ação.
 */
final class AuditLabels
{
    /** Campos que dão nome ao registro, na ordem de preferência. */
    private const NAME_FIELDS = ['name', 'title', 'attachment_original_name', 'original_name'];

    /**
     * Quem agiu, sem expor o admin da plataforma: o acesso de suporte aparece como "Suporte da plataforma"
     * (manutenção) ou como "Nome (acesso de suporte)" (usuário acessado pelo suporte).
     */
    public static function actor(AuditLog $log): string
    {
        $meta = $log->meta ?? [];

        if (($meta['via'] ?? null) === 'platform') {
            return __('settings.logs.actors.platform');
        }

        if ($log->user === null) {
            return __('settings.logs.actors.system');
        }

        if (isset($meta['impersonated_by'])) {
            return __('settings.logs.actors.impersonated', ['name' => $log->user->name]);
        }

        return $log->user->name;
    }

    public static function action(string $action): string
    {
        $explicit = 'settings.logs.actions.'.str_replace('.', '_', $action);

        if (trans()->has($explicit)) {
            return __($explicit);
        }

        [$table, $event] = array_pad(explode('.', $action, 2), 2, null);

        $entity = $table === null ? null : self::entityFor($table);
        $eventKey = 'settings.logs.events.'.$event;

        if ($entity !== null && $event !== null && trans()->has($eventKey)) {
            return $entity.' · '.__($eventKey);
        }

        return $action;
    }

    /**
     * Registro afetado: "Edital", "Orçamento" etc. a partir da classe do model (ou "—" se não há).
     */
    public static function subject(AuditLog $log): string
    {
        if ($log->subject_type === null) {
            return '—';
        }

        $table = Str::snake(Str::pluralStudly(class_basename($log->subject_type)));

        return self::entityFor($table) ?? class_basename($log->subject_type);
    }

    /**
     * Campos alterados em um "updated" (só os nomes; os valores ficam fora da tela).
     */
    public static function changedFields(AuditLog $log): ?string
    {
        $changes = $log->meta['changes'] ?? null;

        if (! is_array($changes) || $changes === []) {
            return null;
        }

        return implode(', ', array_keys($changes));
    }

    /**
     * Resolve o nome do registro afetado de cada log (em lote, por tipo), sempre dentro da empresa.
     * Registros apagados também entram, para o histórico continuar legível.
     *
     * @param  Collection<int, AuditLog>  $logs
     * @return array<string, string> chave "{classe}#{id}" => nome
     */
    public static function resolveSubjects(Collection $logs, int $companyId): array
    {
        $names = [];

        $logs->filter(fn (AuditLog $log) => $log->subject_type !== null && $log->subject_id !== null)
            ->groupBy('subject_type')
            ->each(function (Collection $group, string $type) use (&$names, $companyId) {
                if (! is_subclass_of($type, Model::class) || $type === Company::class) {
                    return;
                }

                $query = $type::query()->withoutGlobalScopes();

                if (Schema::hasColumn((new $type)->getTable(), 'company_id')) {
                    $query->where('company_id', $companyId);
                }

                $query->whereIn('id', $group->pluck('subject_id')->unique()->all())->get()
                    ->each(function (Model $record) use (&$names, $type) {
                        $name = self::subjectName($record);

                        if ($name !== null) {
                            $names[$type.'#'.$record->getKey()] = $name;
                        }
                    });
            });

        return $names;
    }

    /**
     * "Ação: nome do registro", ex.: "Baixou documento: Certidão.pdf". Sem nome conhecido, só a ação.
     *
     * @param  array<string, string>  $names  saída de resolveSubjects()
     */
    public static function describe(AuditLog $log, array $names): string
    {
        $label = self::action($log->action);

        if ($log->subject_type === null || $log->subject_type === Company::class) {
            return $label;
        }

        $meta = $log->meta ?? [];
        $name = $meta['name'] ?? $meta['original_name'] ?? $names[$log->subject_type.'#'.$log->subject_id] ?? null;

        return is_string($name) && $name !== '' ? $label.': '.$name : $label;
    }

    private static function subjectName(Model $record): ?string
    {
        foreach (self::NAME_FIELDS as $field) {
            $value = $record->getAttributes()[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        $number = $record->getAttributes()['number'] ?? null;

        return $number === null || $number === '' ? null : 'nº '.$number;
    }

    private static function entityFor(string $table): ?string
    {
        $key = 'settings.logs.entities.'.$table;

        return trans()->has($key) ? __($key) : null;
    }
}

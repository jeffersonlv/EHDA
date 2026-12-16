<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Company;
use Carbon\CarbonImmutable;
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
            return str_starts_with($log->action, 'auth.login_failed')
                ? __('settings.logs.actors.unidentified')
                : __('settings.logs.actors.system');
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
     * Detalhe do que foi feito, lido do meta da ação (só contagens, datas, status e nomes de campos;
     * nunca valores de texto livre). Ex.: "3 registros", "De Pendente para Venceu todos os itens".
     */
    public static function details(AuditLog $log): ?string
    {
        $meta = $log->meta ?? [];
        $parts = [];

        $fields = self::changedFields($meta);

        if ($fields !== []) {
            $parts[] = __('settings.logs.changed', ['fields' => implode(', ', $fields)]);
        }

        if (isset($meta['rows']) && is_numeric($meta['rows'])) {
            $parts[] = trans_choice('settings.logs.details.rows', (int) $meta['rows'], ['count' => (int) $meta['rows']]);
        }

        if (is_array($meta['items'] ?? null)) {
            $parts[] = trans_choice('settings.logs.details.items', count($meta['items']), ['count' => count($meta['items'])]);
        }

        if (is_array($meta['names'] ?? null) && $meta['names'] !== []) {
            $parts[] = __('settings.logs.details.documents_names', ['names' => implode(', ', $meta['names'])]);
        } elseif (is_array($meta['documents'] ?? null)) {
            $parts[] = trans_choice('settings.logs.details.documents', count($meta['documents']), ['count' => count($meta['documents'])]);
        }

        if (is_array($meta['filters'] ?? null)) {
            $keys = [];

            foreach ($meta['filters'] as $key => $value) {
                if ($key !== 'page' && $value !== null && $value !== '' && $value !== []) {
                    $keys[] = self::filterLabel((string) $key);
                }
            }

            if ($keys !== []) {
                $parts[] = __('settings.logs.details.filters', ['keys' => implode(', ', $keys)]);
            }
        }

        if (isset($meta['tool'])) {
            $parts[] = __('settings.logs.details.tool', ['tool' => $meta['tool']]);
        }

        if (isset($meta['stage'])) {
            $key = 'settings.logs.details.stages.'.$meta['stage'];
            $parts[] = __('settings.logs.details.stage', ['stage' => trans()->has($key) ? __($key) : $meta['stage']]);
        }

        if (($meta['denied'] ?? false) === true) {
            $parts[] = __('settings.logs.details.denied');
        }

        if (isset($meta['reason'])) {
            $key = 'settings.logs.details.reasons.'.$meta['reason'];
            $parts[] = __('settings.logs.details.reason', ['reason' => trans()->has($key) ? __($key) : $meta['reason']]);
        }

        if (($meta['remember'] ?? false) === true) {
            $parts[] = __('settings.logs.details.remember');
        }

        if (is_array($meta['attached'] ?? null) && is_array($meta['detached'] ?? null)) {
            $parts[] = __('settings.logs.details.linked', ['attached' => count($meta['attached']), 'detached' => count($meta['detached'])]);
        }

        if (is_int($meta['users'] ?? null)) {
            $parts[] = trans_choice('settings.logs.details.role_users', $meta['users'], ['count' => $meta['users']]);
        }

        if (is_int($meta['reasons']['quotes'] ?? null)) {
            $parts[] = trans_choice('settings.logs.details.quotes', $meta['reasons']['quotes'], ['count' => $meta['reasons']['quotes']]);
        }

        if (isset($meta['response_days'])) {
            $parts[] = __('settings.logs.details.response_days', ['days' => $meta['response_days']]);
        }

        if (isset($meta['received_at'])) {
            $parts[] = __('settings.logs.details.received', ['date' => CarbonImmutable::parse((string) $meta['received_at'])->format('d/m/Y')]);
        }

        if ($log->action === 'tenders.status_changed' && array_key_exists('to', $meta)) {
            $parts[] = __('settings.logs.details.status', [
                'from' => self::statusLabel($meta['from'] ?? null),
                'to' => self::statusLabel($meta['to']),
            ]);
        }

        if (isset($meta['used_bytes'], $meta['quota_bytes'])) {
            $parts[] = __('settings.logs.details.quota', [
                'used' => self::megabytes((int) $meta['used_bytes']),
                'quota' => self::megabytes((int) $meta['quota_bytes']),
            ]);
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Nomes dos campos alterados: de "updated" (changes) ou de before/after (cadastros e dados da empresa).
     *
     * @param  array<string, mixed>  $meta
     * @return list<string>
     */
    private static function changedFields(array $meta): array
    {
        if (is_array($meta['changes'] ?? null) && $meta['changes'] !== []) {
            return array_keys($meta['changes']);
        }

        $before = is_array($meta['before'] ?? null) ? array_keys($meta['before']) : [];
        $after = is_array($meta['after'] ?? null) ? array_keys($meta['after']) : [];

        return array_values(array_unique(array_merge($before, $after)));
    }

    private static function filterLabel(string $key): string
    {
        $translated = 'settings.logs.filter_keys.'.$key;

        return trans()->has($translated) ? __($translated) : $key;
    }

    private static function statusLabel(?string $status): string
    {
        if ($status === null) {
            return __('settings.logs.details.none');
        }

        $key = 'tenders.status.'.$status;

        return trans()->has($key) ? __($key) : $status;
    }

    private static function megabytes(int $bytes): string
    {
        return number_format($bytes / 1048576, 1, ',', '.').' MB';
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

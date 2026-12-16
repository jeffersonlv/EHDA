<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Str;

/**
 * Rótulos pt_BR da aba "Logs" (Configurações). Ações conhecidas vêm de lang/pt_BR/settings.php
 * (chave com "." trocado por "_"); ações de CRUD automático ("{tabela}.{evento}") são montadas
 * a partir das tabelas e dos eventos. Sem tradução, mostra o código bruto da ação.
 */
final class AuditLabels
{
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

    private static function entityFor(string $table): ?string
    {
        $key = 'settings.logs.entities.'.$table;

        return trans()->has($key) ? __($key) : null;
    }
}

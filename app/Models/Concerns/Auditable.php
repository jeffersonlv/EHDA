<?php

namespace App\Models\Concerns;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Auditoria automática de escrita (OWASP A09, plano M1 3.5): created/updated/deleted
 * viram "{tabela}.{evento}" em audit_logs.
 *
 * - updated: meta.changes = {campo: [antes, depois]} (sem timestamps).
 * - Campos em $auditRedacted (telefone, e-mail — LGPD) e textos longos em $auditSummarized
 *   registram só que mudaram ("changed"), nunca o valor.
 * - Campos em $auditIgnored não entram (ex.: caminho do arquivo, que tem auditoria própria).
 * - Vínculos N:M (sync) não disparam evento: os serviços auditam *_synced.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => $model->writeAudit('created', ['attributes' => $model->auditSnapshot()]));

        static::updated(function (Model $model) {
            $changes = $model->auditChanges();

            if ($changes !== []) {
                $model->writeAudit('updated', ['changes' => $changes]);
            }
        });

        static::deleted(fn (Model $model) => $model->writeAudit('deleted', ['name' => $model->getAttribute('name')]));
    }

    public function auditPrefix(): string
    {
        return $this->getTable();
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function writeAudit(string $event, array $meta): void
    {
        if (AuditLogger::modelEventsMuted()) {
            return;
        }

        app(AuditLogger::class)->log($this->auditPrefix().'.'.$event, $this, $meta);
    }

    /**
     * @return array<string, mixed>
     */
    protected function auditSnapshot(): array
    {
        $snapshot = [];

        foreach ($this->getAttributes() as $field => $value) {
            if ($this->auditSkips($field)) {
                continue;
            }

            $snapshot[$field] = $this->auditHides($field) ? ($value === null || $value === '' ? null : 'set') : $this->auditValue($field);
        }

        return $snapshot;
    }

    /**
     * @return array<string, mixed>
     */
    protected function auditChanges(): array
    {
        $changes = [];

        foreach (array_keys($this->getChanges()) as $field) {
            if ($this->auditSkips($field)) {
                continue;
            }

            $changes[$field] = $this->auditHides($field)
                ? 'changed'
                : [$this->auditOriginal($field), $this->auditValue($field)];
        }

        return $changes;
    }

    private function auditSkips(string $field): bool
    {
        return in_array($field, ['id', 'uuid', 'company_id', 'created_at', 'updated_at'], true)
            || in_array($field, $this->auditIgnored ?? [], true);
    }

    private function auditHides(string $field): bool
    {
        return in_array($field, $this->auditRedacted ?? [], true)
            || in_array($field, $this->auditSummarized ?? [], true);
    }

    private function auditValue(string $field): mixed
    {
        $value = $this->getAttribute($field);

        return $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value);
    }

    private function auditOriginal(string $field): mixed
    {
        $value = $this->getOriginal($field);

        return $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value);
    }
}

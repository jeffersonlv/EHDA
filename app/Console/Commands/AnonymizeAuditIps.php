<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

/**
 * LGPD (P12): apaga o IP das linhas de auditoria mais antigas que o prazo de retenção.
 */
class AnonymizeAuditIps extends Command
{
    protected $signature = 'ehda:anonymize-audit-ips';

    protected $description = 'Apaga o IP de registros de auditoria mais antigos que o prazo de retenção';

    public function handle(): int
    {
        $days = (int) config('ehda.audit_ip_retention_days', 90);

        $count = AuditLog::query()
            ->whereNotNull('ip')
            ->where('created_at', '<', now()->subDays($days))
            ->update(['ip' => null]);

        $this->info("IPs anonimizados: {$count}");

        return self::SUCCESS;
    }
}

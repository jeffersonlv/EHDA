<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Agendamentos
|--------------------------------------------------------------------------
|
| No Hostinger, configure no hPanel um cron a cada minuto (ADR-0014):
|   * * * * * /opt/alt/php83/usr/bin/php ~/domains/<domínio>/ehda/artisan schedule:run >> /dev/null 2>&1
|
| Ordem importa: o worker da fila roda por até 50 s, então fica por último.
|
*/

// A04a (RA3 revista): suspende empresas com pagamento em atraso além de 10 dias. Só suspende.
Schedule::command('ehda:suspend-overdue-companies')->dailyAt('03:30')->withoutOverlapping();

// LGPD (P12): IP da auditoria apagado depois de 90 dias.
Schedule::command('ehda:anonymize-audit-ips')->dailyAt('03:17')->withoutOverlapping();

// ADR-0004 (M2): edital agendado vira "Pendente" até ~1 min depois do horário da sessão (P9).
// Antes do queue:work, que roda por até 50 s.
Schedule::command('ehda:refresh-tender-status')->everyMinute()->withoutOverlapping(5);

// A03b: resumo diário por e-mail na hora local de cada empresa (EHDA_DIGEST_HOUR); reserva o dia por usuário (idempotente).
// Antes do queue:work para o job sair no mesmo minuto.
Schedule::command('ehda:send-digests')->everyMinute()->withoutOverlapping(5);

// ADR-0021: aviso de Web Push quando a sessão de um edital da empresa está perto (um por usuário e edital).
Schedule::command('ehda:send-tender-reminders')->everyMinute()->withoutOverlapping(5);

// A06a: histórico do financeiro. Suspensão automática de assinatura manual todo dia; fotografia do mês fechado no dia 1.
Schedule::command('ehda:finance-events')->dailyAt('00:30')->withoutOverlapping();
Schedule::command('ehda:finance-snapshot')->monthlyOn(1, '01:00')->withoutOverlapping();

// Fila (driver database) processada pelo cron; sem processo longo no servidor compartilhado.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(2);

// P2 (UX): apaga de vez o que passou do prazo do "Desfazer" (60 s), inclusive arquivos.
Schedule::command('ehda:purge-trash')->everyMinute()->withoutOverlapping(5);

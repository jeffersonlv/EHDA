# ADR-0014: Hospedagem no Hostinger, sem serviços externos

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

O Photo Party roda em hospedagem compartilhada do Hostinger, com ambiente local em Docker que espelha o servidor. Usar o mesmo modelo no EHDA aproveita o deploy e a operação já conhecidos.

## Decisão

- Hospedagem compartilhada do Hostinger, document root em `/public`, SSL do Hostinger. Domínio a definir (ex.: subdomínio de `uailabs.net`).
- Sem dependência de serviços externos: nada de Redis, WebSocket, S3/GCS, CDN, Google Fonts, captcha externo ou analytics de terceiros. Fontes servidas pelo próprio domínio.
- Fila `database` + cron do hPanel a cada minuto (`schedule:run`, que chama `queue:work --stop-when-empty --max-time=50`).
- E-mail pelo SMTP do Hostinger.
- Deploy: `git pull` + `composer install` via SSH (`deploy/update.sh`), com `public/build` vindo do CI.
- Ambiente local: o mesmo Docker do Photo Party (`C:\Users\jeffe\CLAUDE\ambienteDev\Ambiente de Desenvolvimento\hostinger-dev`), com vhost `.test`.

## Alternativas consideradas

- VPS: mais controle, mais custo e manutenção; fica como caminho de migração sem mudar o código.

## Consequências

- Requisições curtas e consultas paginadas; nada de processamento pesado síncrono.
- O job de atualização automática do status do edital (ADR-0004) roda pelo cron.

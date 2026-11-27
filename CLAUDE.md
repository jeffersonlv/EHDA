# EHDA — instruções para o Claude Code

SaaS multi-empresa para vender a órgãos públicos por licitação: editais, fornecedores, orçamentos, calculadora de preço e pós-venda (empenho → compra → NF → margem). Leia `SPEC.md` e os ADRs em `docs/decisoes/` antes de cada tarefa.

- Pasta local: `C:\Users\jeffe\CLAUDE\EHDA` · Repositório: `https://github.com/jeffersonlv/EHDA`
- Projeto de referência (mesmo padrão): `jeffersonlv/photoparty` (`C:\Users\jeffe\CLAUDE\photoparty`)
- Idioma do código: inglês (classes, tabelas, rotas). Interface e comentários de negócio: português do Brasil, via arquivos de tradução.

## Stack (não trocar sem um ADR novo)

PHP 8.3 + Laravel 13, MySQL, Blade + Alpine.js (`@alpinejs/csp`) + Tailwind 3, Vite com build no CI, Pest 4. Hospedagem só no Hostinger: fila `database` pelo cron, storage local privado, SMTP do Hostinger. Proibido depender de serviços externos (Redis, WebSocket, S3, CDN, Google Fonts, captcha externo, analytics).

## Regras invioláveis

1. **Isolamento entre empresas (ADR-0003).** Todo model de empresa usa `BelongsToCompany`; `company_id` nunca vem do request; toda rota tem policy; recurso de outra empresa → **404**; UUID nas URLs; arquivos só em `storage/app/private/companies/...`, servidos por rota autorizada. Toda feature nova tem teste de isolamento (empresa A × empresa B).
2. **OWASP Top 10:2025** (SPEC seção 7). Eloquent/bindings sempre, Blade `{{ }}` sempre, uploads validados, throttle no login, `APP_DEBUG=false` em produção.
3. **Regras de negócio no servidor.** O front só exibe.
4. **ADR com status "Proposta" não se implementa.** Se o módulo depende dele, pare e avise.
5. **Responsivo sem perder informação (ADR-0009)**: conferir 390, 768 e 1440 px.

## Como trabalhar

- Um módulo por vez, na ordem do roadmap da `SPEC.md`, com o fluxo de agentes do ADR-0015 (definições em `docs/agentes/`, ativadas em `.claude/agents/`).
- Testes Pest junto com o código; `php artisan test` verde antes de dizer que terminou. Pint sem pendências.
- Antes de adicionar pacote Composer/npm, pergunte; rode `composer audit` e `npm audit`.
- Migrations reversíveis. Seeds de demonstração com duas empresas (A e B).
- Não commitar `.env`, `storage/`, `vendor/`, `node_modules/`.
- Commits pequenos, mensagem em inglês no imperativo.

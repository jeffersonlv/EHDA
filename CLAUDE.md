# EHDA — instruções para o Claude Code

SaaS multi-empresa para vender a órgãos públicos por licitação: editais, fornecedores, orçamentos, calculadora de preço e pós-venda (empenho → compra → NF → margem). Leia `SPEC.md` e os ADRs em `docs/decisoes/` antes de cada tarefa.

- Pasta local: `C:\Users\jeffe\CLAUDE\EHDA` · Repositório: `https://github.com/jeffersonlv/EHDA`
- Projeto de referência (mesmo padrão): `jeffersonlv/photoparty` (`C:\Users\jeffe\CLAUDE\photoparty`)
- Idioma do código: inglês (classes, tabelas, rotas). Interface e comentários de negócio: português do Brasil, via arquivos de tradução.

## Stack (não trocar sem um ADR novo)

PHP 8.3 + Laravel 13, MySQL, Blade + Alpine.js (`@alpinejs/csp`) + Tailwind 3, Vite com build no CI, Pest 4. Hospedagem só no Hostinger: fila `database` pelo cron, storage local privado, SMTP do Hostinger. Proibido depender de serviços externos (Redis, WebSocket, S3, CDN, Google Fonts, captcha externo, analytics). Exceções aceitas por ADR (Jef confirmou em 02/01/2027): Web Push de sessão (ADR-0021), que usa os serviços de push dos navegadores, e a API pública do PNCP (ADR-0023), consultada só pelo coletor do cron e nunca pela tela.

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

## Agente local (Ollama) — delegação de subtarefas

Existe um sub-agente local rodando `qwen2.5-coder:7b` via uma ponte de arquivos em
`C:\Users\jeffe\IA\ollama-agent\` (no Git Bash: `/c/Users/jeffe/IA/ollama-agent/`).
Use-o para economizar tokens em tarefas mecânicas e bem delimitadas. Só funciona quando o
Claude roda no computador do Jef (Claude Code local) ou tem a pasta conectada; agentes na nuvem não o alcançam.

**Quando delegar:** boilerplate (CRUD, DTOs, migrations, factories, seeders, tipos TS a partir de JSON);
testes unitários simples de funções puras; PHPDoc/JSDoc e comentários; regex, conversões de formato e
mapeamentos repetitivos; refactors mecânicos em UM arquivo pequeno.

**Quando NÃO delegar:** arquitetura, design, segurança, auth, multi-tenancy (`BelongsToCompany`, policies,
permissões), billing; debug que exige vários arquivos; qualquer coisa com segredos (.env, tokens, chaves,
dados de clientes) — nunca envie isso no pedido.

**Como usar:**
1. Verifique `status.json`: `state` = `idle` ou `working` e `updated` com menos de 1 min. Senão, avise
   ("rode Agente Ollama.bat") e faça você mesmo.
2. Pedido autocontido: contexto mínimo (cole o trecho relevante), linguagem/framework e versão
   (PHP 8.3, Laravel 13, Pest 4), formato exato da saída.
3. Grave atômico: `inbox/<id>.tmp` e depois renomeie para `inbox/<id>.txt` (ids únicos, ex. `ehda-m3-quote-factory-01`).
4. Polling de `outbox/<id>.md` a cada ~3 s, até 3 min.
5. Se começar com `<!-- ERROR -->` ou estourar o tempo, faça você mesmo.

**Revisão obrigatória:** a saída é rascunho de júnior — revise, corrija, adapte ao estilo do projeto, rode
Pint e testes. Qualidade ruim: descarte e faça você mesmo (no máximo uma nova tentativa). Ao delegar,
informe "→ delegado ao Ollama: <tarefa>" e, ao aplicar, se a saída foi usada como veio, ajustada ou
descartada. Registre cada uso em `docs/ollama-uso.md`.

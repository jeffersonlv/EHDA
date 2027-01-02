# EHDA — Contexto para retomar em uma nova sessão

**Gerado em:** 08/12/2026 · **Atualizado em:** 02/01/2027 (pente fino) · **Estado do código:** A04a, A04c, A05, A06 e A07 (OAuth do MCP) estão no main. M1 a M4, M6, M7, Web Push (ADR-0021), faturamento (ADR-0022) e o A08 de licitações abertas do PNCP também estão no main; o coletor do PNCP roda em produção. A04b (Stripe) está pausado e será o último módulo. A seção 8 deste arquivo é de 09/12/2026 e pode estar desatualizada: conferir o `SPEC.md` (seção 8) e o código antes de usar.

> Cole este arquivo (ou peça para o Claude ler `docs/CONTEXTO-NOVA-SESSAO.md`) no início da nova sessão. Não há senha nem token aqui.

---

## 1. Quem e o quê

- **Jef** (Jeferson), desenvolvedor Laravel sênior em Cork, brasileiro. Dono do **EHDA**.
- **EHDA:** SaaS multiempresa para empresas que vendem a órgãos públicos brasileiros: editais, fornecedores, orçamentos, calculadora de preço e pós-venda (empenho → compra → NF → margem).
- **Papel do Claude:** diretor de TI. Planeja, escreve ADRs, delega o desenvolvimento a subagentes especializados com QA e revisão de segurança, faz o deploy.
- **Idioma:** conversa em português; código em inglês; textos de interface em pt_BR.

## 2. Regras de processo (ADR-0015, revisada em 02/12)

- Sonnet/Haiku para desenvolvimento, QA e revisão; Opus só onde importa.
- **Uma revisão única** (QA + segurança + código) com **uma rodada de correção**.
- Um agente por vez. **Estimativa de custo antes** de cada etapa e **relatório de consumo depois**.
- **Nenhum módulo novo sem aprovação do Jef.**
- Ollama (qwen2.5-coder:7b, ponte em `C:\Users\jeffe\IA\ollama-agent`) para tarefas mecânicas: prompt em inglês, modelo de arquivo e armadilhas conhecidas explícitas; a saída é rascunho de júnior; uso registrado em `docs/ollama-uso.md`.
- Fluxo de cada módulo: plano → fixtures do diretor / rascunho Ollama → dev Sonnet → revisão → uma correção → aceite do diretor → atualizar `SPEC.md` → push.
- **Segredos:** nunca senha ou token no chat. Credenciais vão em arquivo no PC do Jef (`C:\Users\jeffe\CLAUDE\EHDA\_to_delete\`), que ele apaga depois.
- Rodapé de commit: `Co-Authored-By: Claude ...` conforme a sessão indicar.

## 3. Stack e arquitetura

- PHP 8.3 + Laravel 13, MySQL (SQLite nos testes), Blade + Alpine (CSP) + Tailwind 3, Vite, Pest 4, Vitest, Pint.
- Hospedagem compartilhada Hostinger (PHP em `/opt/alt/php83/usr/bin/php`, SSH porta 65002). Fila `database`, cron `* * * * * php artisan schedule:run`.
- **Multiempresa:** `BelongsToCompany`, `company_id` nunca vem da requisição, URLs com UUID, 404 antes de 403, `scopeBindings`.
- **Permissões (ADR-0012):** perfis, 5 ações por módulo, exceções individuais, só o Admin da empresa gerencia; proteção do último Admin com `lockForUpdate`.
- **Dinheiro:** centavos inteiros, sem float. `ceilDiv` no preço final, `roundDiv` meio para cima; quantidades em milésimos; percentuais em pontos-base (bp).
- **Números brasileiros** só na borda (`BrazilianNumber` / `parseNumber`); formulários reexibem valores formatados em pt-BR (risco de ×1000).
- **Calculadora:** o frete é **total** (não por unidade). `final = ceilDiv((custo×q + frete×1000)×10000, q×(10000−t−m))`; veredito "Compensa" quando a margem líquida (bp) ≥ margem desejada (bp).
- **Fixtures independentes:** o diretor gera com Python e elas são a fonte da verdade em Pest e Vitest (`tests/Fixtures/`: calculadora, pós-venda, números BR).
- **Todos os selects** do sistema são combo com busca; **frete é geral**, não por unidade (A02).

## 4. Entregue e aceito (no GitHub, `jeffersonlv/EHDA`, ramo `main`)

M0–M4, M5a, M5b, M6a, M6b, M7 (verde #006437), ADR-0016 (manutenção de empresas pela plataforma e "Acessar como": allowlist de rotas por padrão negado, expira em 60 min, auditoria), logo do cliente, **A01, A02, A03** (A03: faturas e itens, margem tributada, CSV de pós-venda, resumo diário por e-mail com cancelamento assinado, anexos com validação segura de XML).
**A04a (planos e limites), A04c (MCP do plano IA), A05 (link WhatsApp) e A06 (financeiro da plataforma)** também estão no main, segundo o registro do projeto de 09/12/2026. Detalhes em `docs/modulos/`.

Suíte na última rodada de código registrada nesta cópia (A03): ≈ 1664 Pest e 194 Vitest, tudo verde.

## 5. Homologação

- **https://ehda.uailabs.net** (conta `u671917614`), implantação por git via `public/deploy.php` (token `DEPLOY_TOKEN` só no `.env` do servidor); ações `&pull &composer &migrate &clear &optimize &all`; logs de leitura em `&logs=errors` e `&logs=access` (`&status=errors` filtra 4xx/5xx). Sem botão de recarregar demonstração. `deploy/git-bootstrap.sh` (conversão única, já feita pelo Jef com chave dedicada) e `deploy/install.sh` (alternativa; exige MySQL 8.0+/MariaDB 10.2+). `public/build` é versionado.
- E-mail `ehda@uailabs.net` funcionando (SMTP Hostinger, `smtps` porta 465). Detalhes em `docs/homologacao.md`.

## 6. Planos (situação em 09/12/2026)

A04a, A04c, A05 e A06 estão no main. O A04b (Stripe) está pausado e será o último módulo (ADR-0018). A07 (OAuth para o ChatGPT) está no main (commits 9dd18c7 a ffd76d6). As estimativas abaixo são do planejamento original.

| Doc | Assunto | Estimativa |
|---|---|---|
| `docs/modulos/A04-planos-e-assinatura.md` | Planos Silver/Gold/Diamond/IA, limites, teste grátis, Stripe, 46 testes | A04a US$ 6-8 · A04b US$ 8-12 |
| `docs/modulos/A04c-mcp.md` | Servidor MCP (plano IA): token pessoal, isolamento, guia de configuração e exemplos de prompt | US$ 12-17 (+4-6 escrita) |
| `docs/modulos/A05-link-whatsapp.md` | Link `wa.me` em todo telefone, com caixa "é WhatsApp" | US$ 2-3 |
| `docs/modulos/A06-financeiro-admin.md` | Financeiro da plataforma: MRR, histórico, projeção, líquido com saídas | A06a US$ 8-11 · A06b US$ 5-7 |

### Decisões fechadas do A04 (resumo)
- **Planos:** Silver 1 usuário, sem upload, sem e-mail; Gold 5 usuários, 500 MB, resumo semanal; Diamond 15 usuários, 2 GB, resumo diário; **IA** = Diamond + MCP.
- **Preços (R$/mês):** Silver 49 · Gold 79 · Diamond 99 · IA 159. Ciclos: trimestral −5%, semestral −10%, anual 2 meses grátis (Silver 140/265/490; Gold 225/427/790; Diamond 282/535/990; IA 453/859/1.590).
- **Teste grátis:** 1 mês no Diamond, **sem cartão**, um por CNPJ, cai para Silver.
- **Cobrança:** Stripe (Checkout e portal hospedados; nenhum dado de cartão no servidor).
- **Sem cortesia:** plano vem da assinatura; admin da plataforma nunca rebaixa; empresas legado continuam Diamond.
- **Atraso (`past_due`):** 10 dias de tolerância e depois suspensão; faixa fixa abaixo do menu lembrando o pagamento (só Admin); durante o atraso ficam **bloqueados todos os CSV e o MCP**; recuperação automática por webhook.
- **Criação de empresa:** plano obrigatório, assinatura `manual`; admin só **sobe** plano, nunca desce; se a empresa assinar no Stripe, o Stripe passa a mandar.
- **Dados preservados** ao reduzir plano: só bloqueia o novo. **MCP = opção (a):** o cliente conecta a própria IA; não temos chave de IA.

### Decisões do A05 / A04c / A06
- **A05:** telefone com caixa "é WhatsApp" em **todos** os telefones (inclui novos campos de usuário e empresa).
- **A04c:** token pessoal, nasce somente leitura, escrita em duas etapas, empresa vem do token (sem `company_id`), tela do token com guia por cliente de IA e exemplos de prompt; OAuth como etapa posterior.
- **A06:** legado = uma empresa passa a pagar, outra fica **sem cobrança**; só R$; **líquido** com tela de saídas (imposto, investimento, compra) e alíquota de imposto; alertas **só em log** (`FINANCE_ALERTS_MAIL=false`).

### Em aberto (não bloqueiam)
- Alíquota de imposto padrão e vigência (confirmar com o contador).
- Qual das duas empresas legado paga e com que valor/ciclo.
- Pergunta sem resposta: as cores do logo devem combinar com o verde do sistema?

## 7. Pendências técnicas e de operação

- Testes de concorrência em MySQL (dois Admins se rebaixando; dois empenhos no mesmo item).
- Teste de isolamento entre empresas também nas rotas web antes do lançamento.
- Conferir a tela em 768 px; tela de visualização da auditoria.
- **M8, lançamento:** domínio de produção, ambiente separado sem dados de demonstração, backup do banco.
- Opcional: ação "Recarregar demonstração" no `deploy.php`.
- **Limpeza:** apagar `_to_delete\ehda-mail.txt` e a pasta `_to_delete` no PC do Jef e `~/ehda-release.tar.gz` no servidor.

## 8. Sincronização da pasta local do Jef (situação em 08/12, não reverificada em 09/12)

- A pasta `C:\Users\jeffe\CLAUDE\EHDA` é uma **cópia antiga** (02–03/12): repositório parado no primeiro commit e 751 arquivos do GitHub não alinhados. Um `git pull` simples trava; a exclusão de arquivos ainda não foi autorizada para o Git.
- **Dois arquivos só existem nela:** `docs/modulos/M09-mcp.md` e `docs/decisoes/0016-servidor-mcp-para-assistentes-de-ia.md` (plano antigo de MCP; o número 0016 conflita com o ADR de acesso de suporte). O A04c os substitui. Recomendação do diretor: arquivar fora do repositório. **Decisão do Jef pendente.**
- Próximo passo combinado: guardar esses dois, pedir permissão de exclusão e alinhar a pasta ao GitHub.

## 9. Mapa dos documentos

- `SPEC.md` — especificação viva · `docs/decisoes/` — ADRs (0012 permissões, 0015 processo, 0016 acesso de suporte).
- `docs/modulos/` — planos e revisões de cada módulo (M05…M07, A01–A03 e os planos A04–A06).
- `docs/homologacao.md` — ambiente de teste · `docs/ollama-uso.md` — uso do Ollama.
- `design/brand/` e `resources/design/tokens.json` — identidade visual.

## 10. Como começar a próxima sessão

1. Ler este arquivo e `SPEC.md`.
2. Próximo na fila: A07 (OAuth, em andamento). O A04b (Stripe) fica por último (ADR-0018). Não começar módulo novo sem aval do Jef.
3. Respeitar as regras do item 2 (estimativa antes, relatório depois, sem módulo novo sem aval).

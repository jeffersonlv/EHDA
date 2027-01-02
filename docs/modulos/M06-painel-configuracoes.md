# M06 — Dashboard e configurações

> **Situação atual (revisado em 02/01/2027, pente fino):** implementado e no main. Painel, configurações, perfis, usuários e análises de faturamento (ADR-0022) estão no código (`DashboardData`, `BillingAnalytics`, `CompanySettingsController`, `RoleController`, `UserController`). Este arquivo guarda o plano e o histórico das revisões de 2026-11 e 2026-12. As menções a "plano para revisão do diretor", "Proposta" e "bloqueado" abaixo já não valem. Status vigente: `SPEC.md`, seção 8, e os ADRs em `docs/decisoes/` (que estão como Aceita).

- **Autor:** agente `arquiteto` (ADR-0015, revisão de 02/12/2026) · **Data:** 2026-12-02 · **Situação:** plano para revisão do diretor de TI (perguntas na seção 9)
- **Linha do roadmap (SPEC 8):** "M6 Dashboard e configurações — indicadores, alertas, telas de perfis, usuários e permissões individuais, CRUD de empresas (admin da plataforma)".
- **Escopo reduzido por Jef em 02/12/2026:** **sem alertas por e-mail e sem novas exportações CSV.** Os alertas são só dentro do sistema.
- **Base:** M0–M5b aceitos (`master`), staging no ar. Já existem e **são reutilizados, não recriados:** `PermissionManager` (único ponto de escrita: `createRole`, `updateRole`, `deleteRole`, `syncRolePermissions`, `setOverride`, `assignRole`, `setActive`, `deleteUser`, com auditoria e `CrossCompanyException`), `PermissionResolver`, `DefaultRoles::ensureFor`, `RolePolicy`/`UserPolicy` (trait `ManagedByCompanyAdmin`, Gate `manage-company`), `User::guardLastAdmin` (`LastAdminException`), `SessionTerminator`, `EnsureUserIsActive`, `Company::updateSettings` (`document_alert_days`, `timezone`), `CompanyStatus`, `NavigationBadges`, `Navigation` (item `settings.index`, `admin_only`, ainda sem rota), `Money::parse`, `AuditLogger`, `DashboardController` (placeholder vazio) e `Admin\DashboardController` (lista somente leitura de empresas), comandos `ehda:create-company` e `ehda:create-admin`.
- **Este plano não contém código de produção.** Código em inglês; textos pt_BR em `lang/pt_BR/dashboard.php` e `settings.php` (e `admin.php` para a plataforma).
- **Tamanho:** estimativa **≈ 1,5 M4 (≈ 510 mil tokens)**, acima do limite de 1,3 M4 ⇒ **divisão em M6a (dashboard + backlog) e M6b (configurações + plataforma)** (1.4). O diretor aprova uma parte por vez.

---

## 1. Escopo e ADRs

### 1.1 Dentro do M6

**[a] M6a — Dashboard e backlog**

1. **Dashboard da empresa** (substitui o placeholder): 6 cartões de indicadores com link + lista de alertas no sistema (mesmas fontes). Cada cartão só existe com "Ver" no módulo de origem (2.2). Uma consulta agrupada por cartão, sem N+1, isolado por empresa.
2. **Recebimento da compra** (suporte ao cartão de entregas): `purchases.received_at` + ação "Marcar como recebida" (2.4). Sem isso "atrasada" nunca some.
3. **Backlog:** REV2-01 (contagens sem "Ver"), REV3-03 = REV4-07 (entrada numérica brasileira, **um** parser), REV4-05 ("Salvar como nova" sem origem), nota do M5b (visões de auditoria × "Margens"; ver 3.4: **não há tela de auditoria neste módulo**).

**[b] M6b — Configurações e plataforma**

4. **Perfis da empresa:** CRUD + matriz módulos × 5 ações (ADR-0012).
5. **Usuários da empresa:** criar, editar, ativar/desativar, trocar perfil, **ajustes individuais** (Herdar/Permitir/Negar), proteção do último Admin, senha provisória (5.3).
6. **Empresa:** tela com `document_alert_days` e fuso (já lidos por `Company`, hoje sem tela).
7. **Admin da plataforma:** criar empresa + primeiro Admin, editar, suspender/reativar (CRUD web de empresas). Serviço `CompanyProvisioner` extraído do comando `ehda:create-company`.
8. Troca de senha obrigatória no primeiro acesso (`must_change_password`) e tela "Minha senha".

### 1.2 Fora do M6

| Item | Destino |
|---|---|
| E-mails de alerta, resumo diário, convite por e-mail | **Fora** (decisão de Jef, 02/12). _Superado em 02/01/2027:_ os alertas e o resumo diário entraram no A03 (`DigestBuilder`, `SendDailyDigest`). Convite por e-mail continua fora. O link de redefinição por e-mail (`password.request`) segue funcionando |
| Novas exportações CSV (dashboard, usuários, perfis) | **Fora** (decisão de Jef) |
| Tela/relatório de auditoria | **Fora** (P6). _Superado em 02/01/2027:_ existe a tela de auditoria em Configurações (`Settings/AuditLogController`). Regra 3.4 |
| Excluir usuário, excluir empresa | Fora: só desativar/suspender (D8). `PermissionManager::deleteUser` fica sem tela |
| Indicadores de margem no dashboard | Fora: nenhum valor de compra ou margem aparece no dashboard (2.2) |
| Nota fiscal, margem tributada | Pausados desde o M5b |
| Tributo padrão da empresa (`companies.settings`, deixado para o M6 pelo M5, 1.2) | Opcional [b], corta primeiro (P8) |
| 2FA, SSO, política de expiração periódica de senha | Backlog |

### 1.3 ADRs

| ADR | Status | Uso |
|---|---|---|
| 0012 Perfis e permissões | Aceita | Telas de perfis, usuários e ajustes; só Admin gerencia; auditoria do antes/depois; último Admin; Admin ignora ajustes |
| 0003 Isolamento | Aceita | Toda tela nova; `{role}` e `{user}` por UUID no escopo da empresa (404 entre empresas); plataforma sem escopo, só `platform-admin` |
| 0004 Status automático | Aceita | Cartões de sessão e de resultado usam `tenders.status`/`status_pending` (nunca recalculam) |
| 0009 Responsivo | Aceita | Seção 6 |
| 0011, 0013, 0014, 0002, 0015 | Aceitas | Identidade visual; UX; sem serviço externo (clipboard e máscaras em Alpine CSP, sem CDN); stack; processo enxuto |

**Nenhum ADR em "Proposta" é usado. Nada bloqueado.** A convenção de senha provisória (5.3) e a entrada numérica (3.2) são decisões de plano (seção 8), sem ADR novo.

### 1.4 Ordem de trabalho, divisão e corte

**Estimativa (M4 = 1,0 ≈ 340 mil tokens; ±30%):** dashboard + alertas 0,5; recebimento da compra 0,1; parser numérico + REV2-01 + REV4-05 0,2; perfis + matriz 0,2; usuários + ajustes + senha provisória + troca obrigatória 0,35; empresa 0,05; plataforma 0,15 ⇒ **≈ 1,55 M4**.

| Parte | Conteúdo | Estimativa | O que o usuário percebe |
|---|---|---|---|
| **M6a** | itens 1–3 | ≈ 0,8 M4 (≈ 270 mil) | Tela inicial útil, entregas atrasadas, números "1.234,5" corretos |
| **M6b** | itens 4–8 | ≈ 0,75 M4 (≈ 255 mil) — se passar de 1,3 M4 no meio, **cortar a tela "Empresa" e o tributo padrão para um M6c** | Equipe e permissões sem comando de terminal; empresas criadas pelo painel |

Os dois ficam bem abaixo de 1,3 M4. M6b depende do M6a aceito (parser e `must_change_password` não, mas o fluxo de aprovação é um por vez).

**Ordem do M6a:** (1) `BrazilianNumber` + fixture + Vitest + testes (não corta); (2) `DashboardQueries` + permissões por cartão + testes de isolamento e de contagem de consultas (não corta); (3) cartões e alertas (Blade); (4) `received_at` + ação; (5) REV2-01; (6) REV4-05 (corta por último: baixa).
**Ordem do M6b:** (1) migration `must_change_password` + middleware + "Minha senha" (não corta); (2) perfis + matriz; (3) usuários + último Admin + senha provisória; (4) ajustes individuais; (5) plataforma (`CompanyProvisioner` + telas); (6) tela Empresa (corta).

---

## 2. Dashboard [a]

### 2.1 Regras gerais

- `DashboardController` fino: chama `DashboardData::for($user)`. **Nenhuma consulta na view.** Todas as datas pelo `Company::today()`/fuso da empresa (o mesmo helper dos editais; sem `now()` solto).
- **Orçamento de consultas:** um agrupamento por cartão (`COUNT` com `SUM(CASE…)`), mais **uma consulta por fonte** com `limit 5` para a lista de alertas, sem relações em laço (eager load só dos campos exibidos). Máximo **12 consultas** na página inteira (autenticação incluída); teste com 1 e com 60 registros por fonte exige **o mesmo número de consultas**.
- Todas as consultas passam pelo escopo global da empresa (`BelongsToCompany`); nada de `withoutGlobalScope`. Sem cache entre requisições (as contagens são baratas e o índice cobre).
- Índices novos (migration em [a]): `tenders(company_id, status, session_at)` já existe; `quotes(company_id, status, requested_at)` já existe; `documents`: conferir índice por `(company_id, valid_until)` e criar se faltar; `purchases(company_id, received_at, delivery_due_at)` novo; `commitment_notes(company_id, issued_at)` já existe.

### 2.2 Cartões, fonte, permissão e link

| # | Cartão | Cálculo (uma consulta) | Exige | Link | Regra de visibilidade |
|---|---|---|---|---|---|
| 1 | **Sessões nos próximos 7 dias** | `tenders` com `status = scheduled` e `session_at` entre agora e hoje+7 (fuso da empresa), contagem + data da mais próxima | Ver em Editais | `tenders.index` com filtro `status=scheduled&session=7d` | Sem Ver: cartão não renderizado |
| 2 | **Aguardando resultado** | `tenders` com `status = pending` (mesma regra do contador do menu) | Ver em Editais | `tenders.index?status=pending` | idem |
| 3 | **Orçamentos sem resposta** | `quotes` com `status = awaiting`; subcontagem "N há mais de 7 dias" (`requested_at <= hoje−7`) | Ver em Orçamentos | `quotes.index?status=awaiting` | idem |
| 4 | **Documentações** | **vencidas** e **vencendo** em `document_alert_days` (padrão 30) sobre `documents.general()` (mesmo escopo do contador do menu, para os números baterem) | Ver em Documentações | `documents.index` (filtro de atenção já existente) | idem |
| 5 | **Empenhos do mês** | `commitment_notes` com `issued_at` no mês corrente: quantidade e **soma de `amount`** (valor de **venda**) | Ver em Resultado e pós-venda **e** em Editais | sem lista global (P7): mostra os **3 empenhos mais recentes**, cada um com link para `tenders.post-sale.show` | **Valor em R$ só com Ver em Resultado e pós-venda** (M5, P7: o valor de venda é do pós-venda). Sem ele, o cartão some |
| 6 | **Compras: entrega prevista/atrasada** | `purchases` com `received_at is null`: **atrasadas** (`delivery_due_at < hoje`) e **previstas** (`hoje ≤ delivery_due_at ≤ hoje+7`) | Ver em Resultado e pós-venda **e** em Editais | links para `tenders.post-sale.show` dos 3 mais atrasados | **Só contagem e datas, nunca valor.** Nenhum custo, frete, tributo ou margem em lugar nenhum do dashboard, nem com "Margens" (D4). Fornecedor só com Ver em Fornecedores |

**"Margens" e dashboard:** o dashboard **não tem** campo de valor de compra nem de margem; o teste de matriz (8.3) varre o HTML do Operador e do Gestor e exige a ausência dos valores de compra do seed. Valores em R$ aparecem **somente** no cartão 5 (venda).

**Contagem sem "Ver" (decisão sobre REV2-01 — D3):** no dashboard **não há exceção**: sem "Ver" no módulo de origem o cartão e seus alertas **não existem** (nem número). Mesma regra dos contadores do menu (`NavigationBadges` só roda para item visível). Fora do dashboard, a mesma regra vale para os dois pontos do REV2-01 (3.1).

### 2.3 Alertas no sistema

Lista "Atenção" abaixo dos cartões: até **10 itens**, ordenados por urgência (atrasado → vence hoje → próximos), montada de **uma consulta por fonte** (`limit 5` cada) e unida em memória. Itens: sessão em ≤ 7 dias (data/hora), edital aguardando resultado (dias desde a sessão), orçamento sem resposta há > 7 dias, documentação vencida/vencendo (nome e validade), compra com entrega atrasada/prevista (edital, item, data). Cada item leva ao registro; rótulos de produto/fornecedor/órgão seguem o "Ver" de cada módulo (como M3–M5: produto só com Ver em Produtos, fornecedor só com Ver em Fornecedores, órgão só com Ver em Órgãos). Estado vazio: "Nada precisa da sua atenção agora." Rodapé "Ver todos" aponta para a lista filtrada do cartão correspondente. **Sem e-mail.**

### 2.4 Recebimento da compra (suporte ao cartão 6)

- Migration: `purchases.received_at` (date, nullable) + índice (2.1). Reversível.
- Ação **"Marcar como recebida"/"Desfazer"** na tabela de compras do pós-venda (rota `tenders.purchases.received` / `.unreceived`, `PATCH`, dentro do `scopeBindings` do M5). **Autorização: Ver em Editais + Editar em Resultado e pós-venda — sem exigir "Margens"** (diferente de `PurchasePolicy::update`: não toca valor de compra; ability nova `markReceived`). Data = hoje no fuso da empresa, editável não (D5). Auditoria `purchases.received` / `purchases.unreceived` (meta sem valores).
- `received_at` **não** faz parte do `ForgetsInput` financeiro e não é gravável por `PurchaseRequest`.

---

## 3. Backlog [a]

### 3.1 REV2-01 — contagens sem "Ver em Editais" (D3)

Ocultar a coluna "Editais" (`tenders_count`) em `public-bodies.index` e a contagem "Usado em N editais" na lista de Documentações quando o usuário não tem `tenders.view`; o `withCount` nem é executado sem a permissão. Teste: Operador sem Ver em Editais não vê o número no HTML (as contagens de **bloqueio de exclusão** nas mensagens continuam, pois só aparecem a quem já tentou excluir).

### 3.2 REV3-03 / REV4-07 — entrada numérica brasileira (um parser)

**Problema:** hoje, sem vírgula, o ponto é decimal ("1.234" em Quantidade = 1,234). Quem digita o milhar à brasileira subestima 1000×.

**Parser único** `App\Support\BrazilianNumber` (substitui `Money::parse` e `TenderRequest::normalizeQuantity`; `Money::parse` vira alias fino até a remoção) e **espelho** `parseNumber` em `resources/js/pricing.js` (mesmo arquivo do `normalize` atual). Regras normativas (entrada = texto digitado, espaços removidos):

| Entrada | Resultado | Regra |
|---|---|---|
| `1.234,5` · `1234,5` · `1,5` | 1234.5 · 1234.5 · 1.5 | **Com vírgula**: pontos são milhar, vírgula é decimal |
| `1.234` · `12.345` · `1.234.567` | 1234 · 12345 · 1234567 | **Sem vírgula**, grupos de **exatamente 3 dígitos** após ponto, primeiro grupo 1–3 dígitos: o ponto é **milhar** (mudança do REV3-03) |
| `0.001` · `0.5` · `0.500` | decimal | Primeiro grupo `0`: ponto é decimal |
| `1.5` · `12.50` · `1234.5` · `1234.567` | decimal | Qualquer outro caso sem vírgula: ponto é decimal (compatibilidade com o que o servidor já guarda) |
| `1.234.5` · `1,2,3` · `abc` · `` | inalterado | Devolve o texto como veio; a validação (`decimal:0,N`) rejeita |

Perda aceita: "1,234" digitado com ponto ("1.234") agora é mil duzentos e trinta e quatro; quem quer 1,234 digita vírgula. Compensação: **dica no campo** ("Use vírgula para decimais: 1.234,5") nos campos de quantidade e valor, e **prévia "Lido como 1.234,000"** no blur (Alpine, só quantidades).

**Onde se aplica:** **somente na borda** (Form Requests e controllers de entrada), uma vez: `TenderRequest` (quantidade e preço de referência), `StoreQuoteRequest`, `CompareQuotesRequest`, `AnswerQuoteRequest`, `PriceSimulationRequest`, `InformResultRequest`, `CommitmentNoteRequest`, `PurchaseRequest`; no front: `pricing.js` e as linhas Alpine de itens/empenho. **Armadilha obrigatória (risco R1):** `PriceInput`, `TenderResultService` (l. 148), `CommitmentNoteService` (l. 102), `ItemMarginInput` e `AwardedTotal` hoje chamam `Money::parse` **dentro de serviços, sobre valores já normalizados pelo request**. Com a nova regra, "1,500" → "1.500" (decimal canônico) seria relido como 1500 (**erro silencioso de 1000×**). Portanto: serviços e classes puras passam a usar `Money::scaled`/`quantityToMilli` direto, que **só aceitam decimal canônico com ponto**; o parser com heurística existe só na borda. Teste de arquitetura (Pest `arch`/grep): `BrazilianNumber` não é referenciado em `app/Services` nem em `app/Support/{Pricing,PostSale}`.

**Fixture do diretor** `tests/Fixtures/br-number-cases.json` (entradas e esperados, **gerada pelo diretor de forma independente**, como `price-calculator-cases.json`), consumida pelo Pest **e** pelo Vitest (paridade PHP × JS obrigatória). Mínimo 40 casos, incluindo todas as linhas da tabela acima, negativos, espaços, NBSP e limites (`9999999999.999`).

### 3.3 REV4-05 — "Salvar como nova" sem origem

Correção no servidor: a rota `store` aceita `from=<uuid da simulação>` resolvido **no escopo da empresa** (outra empresa/simulação inexistente ⇒ 404); `PriceSimulationService::save` **copia `product_id`, `quote_id` e `tender_item_id` da simulação original** no servidor, independentemente de o usuário ver Orçamentos/Editais/Produtos (copiar o vínculo não revela dado: ele já é dono da simulação). Os `<input hidden>` de origem deixam de ser a fonte de verdade (continuam para o fluxo "nova a partir de orçamento"). Origem forjada no corpo continua ignorada. Testes: usuário sem Ver em Orçamentos/Editais salva como nova e a cópia mantém produto e origem; outra empresa ⇒ 404.

### 3.4 Nota do M5b — auditoria × "Margens"

**Não há tela de auditoria no M6** (P6): a SPEC não a lista no roadmap e o único consumidor é o diretor via banco. **Regra normativa registrada para qualquer visão futura de `audit_logs`:** sem "Ver" em Margens, ocultar de `purchases.*` (`unit_cost`, `freight`, `estimated_tax_pct`), de `post_sale.exported` (`with_financials`) e de qualquer `meta` que traga custo, frete, tributo ou margem; sem "Ver" no módulo de origem, ocultar o assunto. Para não depender da memória do futuro dev: o M6a acrescenta **um teste de arquitetura** que falha se existir rota `audit*` sem a classe `AuditViewFilter` (esqueleto a criar só quando a tela for planejada). Se o diretor decidir incluir a tela agora (P6 alternativa), ela entra no M6b (+0,25 M4) com este filtro.

---

## 4. Banco de dados

| Migration | Parte | Conteúdo |
|---|---|---|
| `add_received_at_to_purchases_table` | a | `received_at` date nullable; índice `(company_id, received_at, delivery_due_at)`; `down` remove |
| `add_documents_validity_index` | a | só se faltar `(company_id, valid_until)` |
| `add_password_flags_to_users_table` | b | `must_change_password` boolean default false; `temporary_password_expires_at` timestamp nullable; `password_changed_at` timestamp nullable. Reversível |

Sem tabelas novas. `roles`, `role_permissions`, `user_permission_overrides` já existem (M0). `companies.status` e `settings` já existem. Nenhum valor derivado do dashboard é gravado.

---

## 5. Configurações e plataforma [b]

### 5.1 Perfis (`RolePolicy`, só Admin da empresa)

- **Lista:** nome, descrição, nº de usuários, selo "Sistema" no Admin. **Criar/editar:** nome (único por empresa, sem diferenciar maiúsculas) e descrição + **matriz** 9 módulos × 5 ações (Margens só Ver/Exportar; `Module::actions()`). Marcar qualquer ação liga **Ver** (também no servidor: `PermissionManager::normalize`); desmarcar Ver com outra ação marcada é ignorado. Salvar chama `updateRole` + `syncRolePermissions` na mesma transação do request.
- **Admin do sistema:** página somente leitura (matriz cheia desabilitada, texto "Acesso total, não pode ser editado"); `PUT`/`DELETE` ⇒ 403 (`ProtectedRoleException`). **Excluir** perfil com usuários ⇒ bloqueado com a contagem ("Há 3 usuários neste perfil. Troque o perfil deles antes."), auditoria `roles.delete_blocked`; perfis padrão Gestor/Operador são editáveis e excluíveis se vazios.
- Perfil de outra empresa ⇒ **404**; usuário não Admin ⇒ **403**.

### 5.2 Usuários

- **Lista** (nome, e-mail, perfil, situação, último acesso, nº de ajustes) com busca e filtro de situação. **Criar:** nome, e-mail (login; único no sistema), perfil. **Editar:** nome, perfil, situação. **Ativar/desativar** (`setActive`): desativar encerra as sessões (`SessionTerminator::terminateAll`) e a conta não entra mais (`EnsureUserIsActive`). **Excluir: não** (D8).
- **Último Admin protegido** em duas camadas: UI desabilita "Desativar" e a troca de perfil quando o usuário é o único Admin ativo (com a frase do motivo), e o servidor trata `LastAdminException` como erro de formulário (422/flash), nunca 500. Testes: desativar, rebaixar e mover o último Admin falham; com dois Admins, um sai.
- **Ajustes individuais** (`UsuarioPermissoes`): matriz módulos × ações; cada célula é `Herdar do perfil | Permitir | Negar` (padrão: herdar); coluna do **efeito** ("Permitido · perfil", "Negado · individual", "Permitido · automático") **calculada pelo servidor** com `PermissionResolver` (uma fonte da regra; o JS só colore o select). Resumo "N ajustes". Salvar aplica só as diferenças via `setOverride` (cada mudança auditada com antes/depois). Alvo Admin do sistema: tela somente leitura ("Admin ignora ajustes"). Módulo/ação inválidos ⇒ 422.
- **Efeito imediato:** `PermissionResolver::forget` já é chamado; sessões abertas passam a valer na próxima requisição (cache só por requisição).

### 5.3 Primeira senha sem e-mail — proposta (D6)

1. O Admin cria o usuário **sem** informar senha. O servidor gera uma **senha provisória** aleatória (14 caracteres de alfabeto sem ambiguidade `0/O/1/l/I`, `random_int`), grava só o hash, marca `must_change_password = true` e `temporary_password_expires_at = agora + 7 dias`.
2. Após salvar, a **mesma resposta** (flash de uma requisição, `Cache-Control: no-store`) mostra uma tela "Usuário criado": e-mail + senha provisória, botão **Copiar** (Alpine, sem biblioteca) e o aviso "Esta senha aparece uma vez. Se for perdida, use 'Redefinir senha'". **Nunca** vai para `audit_logs` (o `AuditLogger::clean` já remove chaves `password*`; teste exige), nem para log, nem para URL, nem para e-mail.
3. **Redefinir senha** (ação do Admin no usuário) repete o processo, encerra as sessões do usuário e audita `users.password_reset_by_admin` (sem a senha).
4. No login com `must_change_password` (ou provisória expirada: bloqueio com "Peça ao administrador uma nova senha provisória"), o middleware novo `EnsurePasswordChanged` (grupo `auth`, antes de `company`) só deixa passar **Minha senha** (`password.change`, `GET`/`PUT`, `throttle`) e o logout. A troca exige senha atual, nova com `Password::defaults()` e mínimo de 12 (mesma regra do `ehda:create-admin`), diferente da atual; limpa as marcas, grava `password_changed_at`, **encerra as outras sessões** e audita `users.password_changed`.
5. **Minha senha** também fica disponível no menu do usuário para todos (troca voluntária).
6. O fluxo "Esqueci a senha" por e-mail continua existindo e, ao concluir, também limpa `must_change_password`.

Primeiro Admin de empresa criada no painel da plataforma usa o mesmo mecanismo (5.4). O comando `ehda:create-company` mantém o comportamento atual (link por e-mail) chamando o mesmo serviço com `delivery = reset_link`.

### 5.4 Plataforma — empresas (`/admin`, `platform-admin`; outros ⇒ 404)

- `App\Services\Platform\CompanyProvisioner` (extraído de `CreateCompany`): valida (nome, razão social, CNPJ com a regra `Cnpj`, e-mail e nome do Admin; CNPJ e e-mail únicos), cria `Company` + `updateSettings(timezone)` + `DefaultRoles::ensureFor` + primeiro usuário Admin, tudo em transação, auditoria `platform.company_created`; devolve a credencial conforme `delivery`: `temporary_password` (painel) ou `reset_link` (comando). O comando passa a ser um adaptador fino sobre o serviço (comportamento e testes atuais preservados).
- **Telas:** lista (já existe em `admin.dashboard`; ganha busca, situação, "Nova empresa", ações), **criar** (empresa + Admin → tela única com a senha provisória uma vez), **editar** (nome fantasia, razão social; **CNPJ não editável** depois de criada, D9), **suspender/reativar** (`CompanyStatus`; suspender encerra as sessões de todos os usuários da empresa em lote e audita `platform.company_suspended/reactivated`). **Sem excluir empresa** (D8: `cascadeOnDelete` apagaria todos os dados).
- `ehda:create-admin` (admin da plataforma) **não muda**: continua comando (senha oculta no terminal); criar outros admins de plataforma pela web fica fora.
- `CompanyPolicy` ganha `viewAny/create/update/suspend` só para `is_platform_admin`; o middleware `platform-admin` continua dando 404 ao resto. Plataforma não enxerga perfis, usuários nem dados de negócio da empresa (a lista mostra só contagem de usuários, como hoje).

---

## 6. Rotas, controllers e policies

**M6a** (`routes/web.php` e `routes/post-sale.php`): `GET /dashboard` (`dashboard`, já existe; `DashboardController` + `App\Services\Dashboard\DashboardData`); `PATCH /tenders/{tender}/purchases/{commitmentNoteItem}/received` e `DELETE …/received` (`tenders.purchases.received` / `.unreceived`, `can:markReceived`, dentro de `scopeBindings`).

**M6b** — `routes/settings.php` (acrescentar ao `foreach` de `bootstrap/app.php`), grupo `['auth','company']`, prefixo `settings`, nome `settings.`, `scopeBindings`; toda rota com `->can(...)` e `authorize` no controller; `{role}`/`{user}` por UUID resolvido na empresa de quem age (`User::resolveRouteBinding` já faz; `Role` pelo escopo global).

| Método | URI | Nome | Autorização |
|---|---|---|---|
| GET | `/settings` | `settings.index` (leva ao primeiro item; é o destino do menu) | `manage-company` |
| GET/POST | `/settings/roles`, `/settings/roles/create` | `roles.index/create/store` | `RolePolicy` |
| GET/PUT/DELETE | `/settings/roles/{role}` | `roles.edit/update/destroy` | `update`/`delete` (Admin do sistema ⇒ 403) |
| GET/POST | `/settings/users`, `/settings/users/create` | `users.index/create/store` | `UserPolicy` |
| GET/PUT | `/settings/users/{user}` | `users.edit/update` | `update` |
| PATCH | `/settings/users/{user}/active` | `users.active` | `update` |
| POST | `/settings/users/{user}/reset-password` | `users.reset-password` | `update`, `throttle` |
| GET/PUT | `/settings/users/{user}/permissions` | `users.permissions.edit/update` | `update` |
| GET/PUT | `/settings/company` | `company.edit/update` | `manage-company` |
| GET/PUT | `/account/password` | `password.change` (grupo `auth`, fora de `company`) | autenticado |
| GET/POST/PUT/PATCH | `/admin/companies…` | `admin.companies.index/create/store/edit/update/status` | `platform-admin` + `CompanyPolicy` |

`/create` antes dos parâmetros. Form Requests: `RoleRequest` (nome único por empresa, `matrix` só módulos/ações do enum), `UserRequest` (e-mail único; `role` uuid `exists` **escopado pela empresa de quem age**), `UserPermissionsRequest` (`overrides.{module}.{action}` ∈ `inherit|allow|deny`, validado contra `Module::supports`), `ChangePasswordRequest`, `CompanySettingsRequest` (`document_alert_days` inteiro 1–365, `timezone` em lista `DateTimeZone`), `CompanyRequest` (plataforma). `company_id`, `role_id` numérico, `is_platform_admin`, `active` fora de rota própria e flags de senha **nunca** vêm do corpo. Admin da plataforma nas rotas da empresa ⇒ 404 (como M1–M5).

**Auditoria nova:** `roles.delete_blocked`, `users.created`, `users.password_reset_by_admin`, `users.password_changed`, `company.settings_updated` (antes/depois), `platform.company_updated`, `platform.company_suspended/reactivated`, `purchases.received/unreceived`. Os eventos `permissions.*` e `users.activated/deactivated` já saem do `PermissionManager`.

---

## 7. Telas e responsividade

Comum: `<x-layouts.app>`, `page-header`, `form/*`, `row-actions`, `confirm-form`, `empty-state`, `form-actions` fixo no rodapé < 1024 px, `pagination`; novos `components/dashboard/{stat-card,alert-list}`, `components/settings/{permission-matrix,override-matrix,credential-box}`. Nenhum hexadecimal na view; larguras por classes utilitárias (CSP `style-src 'self'`); alvos ≥ 44 px; sem rolagem horizontal; sem requisição externa.

| Tela | Referência | 390 px | 768 px | 1440 px |
|---|---|---|---|---|
| Dashboard [a] | `Main`, `Resp02Main` | cartões em **1 coluna** (número grande + rótulo + link), alertas em **cards** abaixo; cartões sem permissão não ocupam lugar | cartões 2 colunas, alertas em tabela compacta | cartões em 3 colunas × 2 linhas; alertas em tabela ao lado/abaixo |
| Configurações — hub com abas Perfis · Usuários · Empresa [b] | `Configuracoes`, `Resp21` | abas viram **seletor/lista rolável**; lista de perfis e usuários em **cards** | tabela compacta | tabela do protótipo |
| Perfil: editar/criar [b] | `PerfilEditar`, `Resp22` | matriz vira **um card por módulo** com 5 chaves ("Ver ligado automaticamente" como texto); salvar fixo no rodapé | matriz em tabela | matriz completa 9 × 5 |
| Permissões individuais [b] | `UsuarioPermissoes`, `Resp23` | **um card por módulo**, 5 selects empilhados com o efeito ao lado; resumo "N ajustes" no topo | tabela | tabela com efeito por célula |
| Usuário criado (senha provisória) [b] | — (reusa `credential-box`) | caixa única com e-mail, senha e botão Copiar; aviso "aparece uma vez" | idem | idem |
| Minha senha [b] | `Login` como base | formulário 1 coluna | idem | idem |
| Admin: empresas [b] | `admin/dashboard` existente | cards | tabela | tabela |

Textos de estado (sem acesso, só leitura, último Admin) via `lang`; `TranslationKeysTest` verde.

---

## 8. Testes obrigatórios

Padrão M0–M5: dados de outras empresas criados **antes** do `actingAs`; helpers `memberFor`, `companyAdminFor`, `platformAdmin`, `roleOf`, `PermissionManager` para perfis sob medida, `travelTo`.

### 8.1 Unitários e fixtures

- `br-number-cases.json` (do diretor) em Pest **e** Vitest (paridade); teste de arquitetura R1 (3.2).
- `DashboardData`: janelas de data (limites de hoje, +7, −7, fuso da empresa em virada de dia), mês corrente (1º/último dia), `received_at` exclui a compra.

### 8.2 Isolamento A × B — `tests/Feature/Tenancy/DashboardSettingsIsolationTest.php`

Inventário de rotas novas (`RouteArchitectureTest`). Dashboard da empresa A com dados da B no mesmo banco: contagens e alertas só da A. `{role}`, `{user}` da B ⇒ 404 (perfil, usuário, ajustes, redefinir senha, ativar); `role` uuid da B no corpo de `UserRequest` ⇒ erro de validação; tentativa de `company_id`/`is_platform_admin` no corpo ignorada. Marcar compra de outra empresa/outro edital como recebida ⇒ 404 (A × A'). Admin de A não altera `document_alert_days` da B (rota não aceita empresa).

### 8.3 Permissões e visibilidade — `tests/Feature/Permissions/`

- Cada cartão some sem o "Ver" da fonte; cartão 5 sem Ver em Resultado e pós-venda some **inclusive o valor**; cartão 6 nunca mostra valor. **Varredura do HTML** do dashboard para Operador e Gestor: nenhum `unit_cost`, frete, tributo ou margem do seed.
- Não Admin em qualquer rota de `settings.*` ⇒ 403 (Gestor e Operador); Admin da plataforma ⇒ 404; plataforma só com `platform-admin`.
- `markReceived` funciona com Editar em pós-venda **sem** Margens e é 403 sem Editar.
- REV2-01 (3.1) e REV4-05 (3.3) conforme descritos.

### 8.4 Fluxos — `tests/Feature/Settings/*`, `tests/Feature/Admin/*`

- **Perfis:** criar com matriz; "Ver" ligado automaticamente; nome duplicado; Admin do sistema imutável; excluir com usuários bloqueado; auditoria com antes/depois.
- **Usuários:** criar gera senha provisória exibida **uma vez** (recarregar não mostra), hash no banco, `must_change_password`; login com provisória ⇒ forçado a "Minha senha" (qualquer outra rota redireciona); troca invalida senha antiga e outras sessões; provisória expirada bloqueia; senha **nunca** em `audit_logs`, log ou HTML posterior; redefinir encerra sessões; desativar impede login e derruba sessão aberta; e-mail duplicado.
- **Último Admin:** desativar, rebaixar, trocar perfil do único Admin ⇒ erro amigável (não 500); com dois, passa.
- **Ajustes individuais:** permitir sobre perfil sem acesso, negar sobre perfil com acesso, herdar remove a linha; efeito exibido = `PermissionResolver`; Admin do sistema ignora ajustes; auditoria por mudança; vale na requisição seguinte.
- **Plataforma:** criar empresa + Admin (perfis padrão criados, CNPJ/e-mail únicos, senha provisória uma vez); comando `ehda:create-company` continua verde via serviço; suspender impede login e derruba sessões; reativar volta; CNPJ não editável; sem rota de exclusão.
- **Dashboard:** teste de **consultas** (`DB::listen`): ≤ 12 e idêntico com 1 × 60 registros por fonte.

### 8.5 Segurança

Throttle em login, troca e redefinição; CSRF; `Cache-Control: no-store` na tela de senha provisória; sem IDOR por `id` numérico (só UUID); nenhuma query string com dados pessoais; CSP sem violação; `composer audit`/`npm audit` limpos.

---

## 9. Critérios de aceite (verificáveis)

| # | Critério | Parte | Como verificar |
|---|---|---|---|
| A1 | Suíte verde | a, b | `php artisan test` sem `skip`, `npx vitest run`, `vendor/bin/pint --test` |
| A2 | Migrations reversíveis | a, b | `migrate:fresh --seed` → `rollback --step=N` → `migrate` (SQLite; **MySQL no staging** na primeira subida) |
| A3 | Dashboard com 6 cartões e alertas | a | seed da empresa A: números iguais aos das listas filtradas (clicar no cartão ⇒ mesma contagem) |
| A4 | Permissões do dashboard | a | Operador padrão: cartões só dos módulos que vê; nenhum valor de compra/margem no HTML; empenho em R$ só com pós-venda |
| A5 | Barato | a | consultas ≤ 12 e constantes entre 1 e 60 registros por fonte |
| A6 | Entregas | a | compra atrasada aparece; "Marcar como recebida" (Operador sem Margens) a remove do cartão e do alerta |
| A7 | Números brasileiros | a | fixture verde em Pest e Vitest; "1.234,5" ⇒ 1234,5; "1.234" ⇒ 1234 em Quantidade; reenvio de valor já normalizado não é relido (R1) |
| A8 | REV2-01 / REV4-05 | a | testes de 3.1 e 3.3 |
| A9 | Perfis e matriz | b | criar "Compras" com Orçamentos ver+criar e Fornecedores ver; "Ver" automático; Admin intocável |
| A10 | Usuários e senha | b | criar usuário ⇒ senha provisória uma vez ⇒ primeiro login troca a senha ⇒ acesso normal; nada em auditoria |
| A11 | Ajustes e último Admin | b | testes de 8.4; nenhuma tela ou rota deixa a empresa sem Admin ativo |
| A12 | Plataforma | b | criar, editar, suspender e reativar empresa pelo painel; comando antigo íntegro |
| A13 | Isolamento | a, b | 8.2 verde com inventário e A × A' |
| A14 | Auditoria | b | toda mudança de perfil, permissão, ajuste, usuário, senha, empresa gera linha com `company_id` certo e sem segredo |
| A15 | Responsivo | a, b | QA em **390, 768 e 1440 px** contra `Main/Resp02`, `Configuracoes/Resp21`, `PerfilEditar/Resp22`, `UsuarioPermissoes/Resp23` (só telas alteradas): cards no celular, salvar fixo, alvos ≥ 44 px, sem rolagem horizontal, sem violação de CSP |
| A16 | Tradução e dependências | a, b | `TranslationKeysTest` verde; nenhum pacote novo |

---

## 10. Decisões deste plano

| ID | Decisão | Motivo |
|---|---|---|
| D1 | Dividir em M6a (dashboard + backlog) e M6b (configurações + plataforma) | ≈ 1,55 M4 > 1,3 M4 (ADR-0015, revisão de 02/12); o M6a já entrega valor visível |
| D2 | Alertas só no sistema, sem e-mail e sem CSV novo | Escopo reduzido por Jef em 02/12 |
| D3 | Sem "Ver" no módulo de origem, o cartão/alerta/contagem **não existe**; REV2-01 corrigido ocultando as duas contagens | Mesma regra dos contadores do menu; coerência com ADR-0012 |
| D4 | Dashboard não mostra valor de compra nem margem, nem com "Margens"; R$ só no cartão de empenhos (venda → pós-venda) | Menor superfície; honra o M5 (P7) e o ADR-0012 |
| D5 | `purchases.received_at` + "Marcar como recebida" com Editar em pós-venda (sem Margens); data = hoje | Sem isso "atrasada" nunca some; não toca valores financeiros |
| D6 | Senha provisória única, exibida uma vez, 7 dias de validade, troca obrigatória, nunca auditada | Sem e-mail (SMTP pode cair) e sem segredo em trilha |
| D7 | Parser numérico único **só na borda**, com milhar "ponto + 3 dígitos" sem vírgula; serviços recebem decimal canônico | Fecha REV3-03/REV4-07 sem reabrir o risco de reler valor já normalizado (R1) |
| D8 | Sem excluir usuário nem empresa: só desativar/suspender | Preserva histórico (`created_by`) e evita `cascadeOnDelete` destrutivo |
| D9 | CNPJ da empresa imutável depois de criada | Identifica o tenant; correção por suporte |
| D10 | `PermissionManager` continua sendo o único ponto de escrita; controllers finos; efeito individual calculado pelo `PermissionResolver` | Uma fonte da regra; zero duplicação em JS |
| D11 | Sem tela de auditoria; regra de visibilidade registrada + teste de arquitetura | A SPEC não pede; evita vazar "Margens" por trilha |
| D12 | `CompanyProvisioner` compartilhado entre comando e painel | Uma implementação do "criar empresa" |

---

## 11. Perguntas para o diretor de TI

| # | Pergunta | Padrão recomendado se não houver resposta |
|---|---|---|
| P1 | Aprovar a divisão **M6a** (dashboard + backlog) e **M6b** (configurações + plataforma), uma parte por vez? | Sim; aprovar só o M6a agora e estimar o M6b depois do aceite |
| P2 | Cartão de entregas atrasadas: aceitar a coluna `received_at` e a ação "Marcar como recebida" (sem exigir Margens)? | Sim (D5). Sem ela o cartão 6 não pode existir |
| P3 | Cartão "Documentações": só documentos **gerais** (mesmo número do menu) ou também os **específicos** de editais? | Só gerais (consistência com o contador) |
| P4 | Janela dos alertas: sessões em **7 dias**, orçamento sem resposta a partir de **7 dias**, entregas previstas em **7 dias**, documentos pelo `document_alert_days` (30)? Fixos ou configuráveis por empresa? | Fixos em 7 dias (só o de documentos é configurável) |
| P5 | Senha provisória: validade de **7 dias** e troca obrigatória no primeiro acesso, como em 5.3? Aceita a regra "e-mail é o login mesmo sem enviar e-mail"? | Sim a ambos |
| P6 | Incluir já uma **tela de auditoria** (Admin vê quem mudou o quê)? | Não; fica registrada a regra de "Margens" (3.4). Se sim: +0,25 M4 no M6b |
| P7 | Cartão de empenhos sem lista global: aceitar mostrar os 3 mais recentes com link, em vez de criar uma lista de empenhos? | Sim |
| P8 | Incluir o **tributo padrão da empresa** (`default_tax_pct` em `settings`, prefill da compra quando não há simulação)? | Não agora; entra só se sobrar orçamento no M6b |
| P9 | Contagem "Editais" em Órgãos e "Usado em N editais" em Documentações: **ocultar** sem Ver em Editais (REV2-01) ou aceitar como está? | Ocultar |
| P10 | Parser: aceitar a perda de "1.234" digitado como 1,234 (agora = 1234) em troca de evitar o erro de 1000×? | Sim, com dica no campo e prévia "Lido como…" |
| P11 | Quem pode criar usuário/perfil: só o perfil Admin (ADR-0012) — confirmar que Gestor **não** gerencia equipe? | Confirmado: só Admin |

---

## 12. Tarefas para o Ollama (`qwen2.5-coder:7b`)

Regra do `CLAUDE.md`: só tarefas **mecânicas, autocontidas e bem especificadas**; saída é rascunho de júnior, sempre revisada, com Pint e testes; registrar em `docs/ollama-uso.md`. Verificar `status.json` antes (o Ollama só é alcançável com o Claude Code local); se estiver fora, o dev faz.

**Pode ir:**

| Id sugerido | Tarefa | Entrada | Revisão obrigatória |
|---|---|---|---|
| `ehda-m6-mig-received-at-01` | Migration `add_received_at_to_purchases_table` | tabela da seção 4 | `down`, índice, nome da tabela |
| `ehda-m6-mig-password-flags-02` | Migration `add_password_flags_to_users_table` | seção 4 | tipos nulos, `down` |
| `ehda-m6-lang-dashboard-03` | Esqueleto de `lang/pt_BR/dashboard.php` e `settings.php` com as chaves que o dev listar e o texto pt-BR fornecido | lista de chaves + textos | acentos, plural (`trans_choice`), chaves usadas × existentes |
| `ehda-m6-lang-modules-04` | Rótulos pt-BR de estados ("Herdar do perfil", "Permitir", "Negar", "Sistema") | lista | — |
| `ehda-m6-fixture-inputs-05` | **Entradas** (sem esperado) de ~40 casos para `br-number-cases.json` no formato do `price-calculator-cases.json` | tabela 3.2 | o diretor confere faixas e escreve os **esperados de forma independente** |
| `ehda-m6-factories-06` | Ajustar factories de `User` (estados `mustChangePassword`, `inactive`) e `Role` | colunas da seção 4 | `company_id` do pai |
| `ehda-m6-views-credential-07` | Markup estático Blade/Tailwind da `credential-box` (sem lógica) | classes dos componentes existentes | CSP, alvos 44 px, `{{ }}` |

**NÃO vai para o Ollama:** `BrazilianNumber` e o espelho JS, qualquer regra da tabela 3.2 e valores esperados da fixture; `DashboardData` e as consultas; policies, Form Requests, `PermissionManager`/`CompanyProvisioner`/senha provisória, `EnsurePasswordChanged`, `SessionTerminator`; rotas e `scopeBindings`; auditoria; testes de isolamento, permissões, segurança e de contagem de consultas.


## Respostas do diretor de TI (02/12/2026)

Jef aprovou M5b → M6 → M7 (sem e-mail, sem CSV novo). Respostas com os padrões recomendados:

- **P1 — Divisão:** sim. **M6a** (painel + backlog + `received_at`) e, em seguida, **M6b** (perfis, usuários, ajustes, senha provisória, empresas), cada um com sua revisão. Ambos dentro do intervalo já aprovado por Jef.
- **P2 — `received_at` e "Marcar como recebida":** sim (Editar em pós-venda, sem Margens). Migration pronta: `2026_12_05_000001_add_received_at_to_purchases_table.php`.
- **P3 a P9, P11:** padrões recomendados do plano (documentos só gerais; janelas de 7 dias; senha provisória válida 7 dias; sem tela de auditoria no M6; 3 empenhos mais recentes; sem tributo padrão; ocultar contagens sem Ver; só o Admin da empresa gerencia a equipe — já decidido por Jef no ADR-0012).
- **P10 — "1.234" = mil duzentos e trinta e quatro:** sim (convenção brasileira), com a dica e a prévia "Lido como" do plano.
- **Exigência adicional do diretor (risco R1b):** todo formulário que **reexibe** um valor gravado (edição de item do edital, orçamento, simulação, resultado, empenho, compra) deve mostrá-lo **formatado em pt-BR** ("1,5", "1.234,567", "11,20"), nunca o decimal canônico do banco ("1.500"). Sem isso, salvar sem alterar multiplicaria a quantidade por 1000. Teste obrigatório: abrir cada formulário de edição com quantidade 1,5 e preço 1.234,56, reenviar sem mudar nada e conferir que o banco não mudou.
- **Fixture:** `tests/Fixtures/br-number-cases.json` (50 casos; `expected: null` = inválido, o parser devolve o texto como veio), gerada pelo diretor.

---

## Implementação do M6a

Entregue: dashboard (6 cartões + lista "Atenção"), "Marcar como recebida", backlog REV2-01, REV3-03/REV4-07, REV4-05, teste de arquitetura da auditoria. Nada de [b].

**Parser (R1).** `App\Support\BrazilianNumber` (`parse`/`tryParse`) e espelho `parseNumber` em `resources/js/pricing.js`; a fixture `br-number-cases.json` roda no Pest (`BrazilianNumberTest`) e no Vitest (`brazilianNumber.fixture.test.js`). Só os Form Requests e controllers o chamam; `Money::parse` foi removido e `Money::scaled/quantityToMilli/percentToBasisPoints` aceitam só decimal canônico. Teste de arquitetura (`tests/Arch`) proíbe `BrazilianNumber` em `App\Services`, `App\Support\{Pricing,PostSale}` e `App\Models`. O teste da fixture do pós-venda converte o texto pt-BR do diretor na "borda" do teste (`br()`).

**R1b.** Descoberta importante: o `old()` guarda o texto digitado (o Form Request normaliza só a própria cópia), então nos formulários o `old()` aparece como foi digitado e o valor vindo do banco passa por `Money::input` (milhar e vírgula) / `Money::inputTrim` (quantidade e percentual, sem zeros finais). Corrigidos: `data-quantity` do formulário de resultado (era decimal canônico lido pelo JS como milhar), link de exportação do comparativo (quantidade canônica reaberta pelo parser), conta da calculadora e totais das telas de resultado e empenho (leem o texto pela borda). `tests/Feature/Review/BrazilianNumberRoundTripTest.php`: edital, orçamento, simulação, resultado, empenho e compra com quantidade 1,5 e preço 1.234,56 reenviados sem mudança (banco igual), mais volta de erro de validação.

**Painel.** `App\Services\Dashboard\DashboardData`: uma consulta por fonte com função de janela (`count/sum over ()`), `limit` nas linhas; 5 consultas no painel e, com o menu reaproveitando as contagens (`NavigationBadges::remember`, descartadas no `terminating`), 9 no teste (+3 em produção com sessão em banco = 12; o teste exige ≤ 12 e idêntico com 1 e 60 registros). Janela de sessões = a do filtro `period=next7` da lista; colunas `date` com limites abertos (iguais em MySQL e SQLite). Cartão de empenhos soma `round(amount*100)` em centavos. Valores de compra, frete, tributo e margem nunca são lidos. Desvio: alertas misturam editais e sessões numa só consulta (pendentes primeiro), limite 5 por fonte e 10 no total.

**Recebimento.** Rotas `PATCH/DELETE /tenders/{tender}/purchases/{commitmentNoteItem}/received`, ability `PurchasePolicy::markReceived` (Editar em pós-venda + Ver em Editais, sem Margens), `saveQuietly` + auditoria `purchases.received/unreceived` sem valores.

**Outros.** REV2-01 (colunas e `withCount` só com Ver em Editais). REV4-05: `store?from=<uuid>` resolvido no escopo da empresa (404 fora dele) e cópia de produto/orçamento/item no serviço. Seeder: empenho de hoje e entrega atrasada no PE 081; compras do PE 112 marcadas como recebidas. Nota do M5b: teste que falha se existir rota `audit*` sem `App\Services\Audit\AuditViewFilter`.

**Verificação.** Suíte Pest, Vitest, Pint, `npm run build`, `migrate:fresh --seed` e rollback + migrate da migration `received_at` (o rollback apaga os valores da coluna; reexecutar o seed). Capturas do painel (Admin e Operador, 390 e 1440 px) sem rolagem horizontal; apagadas.

### Correções da revisão (M06a-revisao.md, rodada única)

- **REV7-01:** alertas de documento e de entrega comparam datas (`toDateString`) no fuso da empresa; "vence hoje"/"entrega hoje" não são mais vencido/atrasado e concordam com os cartões (teste na virada da meia-noite de São Paulo).
- **REV7-02:** o teste de auditoria testa nome e URI separadamente, com `audit|auditoria|activity|history|historico`.
- **REV7-03:** `BrazilianNumber` devolve o texto como veio se o UTF-8 for inválido (nunca `''`).
- **REV7-04:** CSV de simulações sem separador de milhar em todas as colunas.
- **REV7-05:** marcar recebida/desfazer são idempotentes (sem regravar data nem auditoria).
- **REV7-06:** contagem de fornecedores em Produtos só com Ver em Fornecedores (coluna e `withCount`).
- **REV7-07 (decisão do diretor):** no máximo 3 alertas por tipo dentro dos 10; editais usam `row_number()` por tipo na mesma consulta (contagem de consultas inalterada). Requisito de implantação: MySQL 8.0+ (funções de janela).

## Aceite do M6a (02/12/2026)

**M6a aceito pelo diretor de TI.** Revisão: aprovado com correções (0 alta, 1 média, 6 baixas), todas corrigidas (ver `M06a-revisao.md`). Requisito novo: MySQL 8.0+ / MariaDB 10.2+.

---

## Implementação do M6b

Entregue: senha provisória e troca obrigatória, "Minha senha", perfis com matriz, usuários, ajustes individuais, tela Empresa e administração de empresas pela plataforma. Sem e-mail em nenhum ponto.

**Senha (5.3).** `PasswordManager` (14 caracteres sem `0/O/1/l/I`, `random_int`; só o hash no banco; validade de 7 dias; troca encerra as outras sessões via `SessionTerminator::terminateOthers`). A credencial vai por flash de sessão **criptografado** (`OneTimeCredential`) a uma rota GET própria (`settings.users.credentials`, `admin.companies.credentials`) com `Cache-Control: no-store`; sem flash (recarregar) volta à lista. `EnsurePasswordChanged` está no grupo `web` (cobre também `/admin`): só `password.change`, `password.change.update` e `logout` passam; provisória vencida encerra a sessão e o login mostra a mensagem específica (somente após acertar a senha, sem enumerar e-mails). "Esqueci a senha" também limpa as marcas. Throttles novos: `password-change` (5/min) e `password-reset-admin` (10/min), por usuário.

**Perfis/usuários/ajustes.** Controllers finos; transações em `RoleService`, `UserService` e `OverrideUpdater` (o teste de arquitetura proíbe `DB` em controllers); toda escrita de permissão passa pelo `PermissionManager`. O efeito exibido por célula vem do `PermissionResolver` (`OverrideMatrix`). `LastAdminException` e `ProtectedRoleException` têm render global (volta com mensagem; 422 em JSON), nunca 500. Desativar usuário encerra suas sessões. Extras de segurança: ninguém desativa nem redefine a própria conta pela tela. O e-mail do usuário não é editável (é o login).

**Plataforma.** `CompanyProvisioner` (regras compartilhadas com o comando, `delivery` = `reset_link` ou `temporary_password`), `CompanyManager` (editar nome/razão social; suspender encerra as sessões da empresa em uma consulta). CNPJ imutável; sem rota de exclusão.

**Desvios do plano.** (1) A lista de empresas continua em `admin.dashboard` (não `admin.companies.index`). (2) `settings.index` redireciona para Usuários (primeira aba). (3) Tela Empresa entregue (não foi preciso cortar). (4) Select de ajuste usa o rótulo curto "Herdar". (5) A varredura de isolamento do M1 passou a incluir `{role}`; `{user}` não usa `BelongsToCompany` e é coberto por `tests/Feature/Tenancy/SettingsIsolationTest.php`.

**Verificação.** Pest (1503), Vitest, Pint, `npm run build`, `migrate:fresh --seed` e rollback + migrate da migration `add_password_flags_to_users_table`. Capturas da matriz de perfil e dos ajustes (390 e 1440 px) sem rolagem horizontal; apagadas.

### Correções da revisão (M06b-revisao.md, rodada única)

- **REV8-01:** em `/admin/companies/{company}` a plataforma lista os Admins da empresa e reemite a senha provisória de qualquer um (`POST …/admins/{admin}/password`, `throttle:password-reset-admin`): mesmo fluxo de exibição única (`no-store`), encerra as sessões do usuário, gira o `remember_token`, auditoria `platform.admin_password_reissued` sem a senha. Usuário que não é Admin da empresa ou é de outra empresa ⇒ 404.
- **REV8-02:** `User::loginCapableAdmins` (ativo, empresa ativa e sem provisória vencida) alimenta a guarda do último Admin e o aviso da lista. Ninguém troca o próprio perfil (servidor e tela, como a desativação).
- **REV8-03:** `PermissionManager::assignRole` apaga os ajustes individuais ao trocar o perfil (auditoria `permissions.overrides_cleared`, com o antes); o formulário avisa antes de salvar.
- **REV8-04:** desativar usuário e suspender empresa giram o `remember_token` (e zeram `remember_issued_at`); troca e redefinição de senha já giravam.
- **REV8-05:** e-mail duplicado (usuário e primeiro Admin) responde sempre "Este e-mail não pode ser usado.".
- **REV8-06:** senha atual errada em "Minha senha" gera `auth.password_change_failed` (usuário e IP, nunca o valor).
- **REV8-07:** `UserService::update` trava a empresa na primeira instrução da transação e relê o alvo; a consulta da guarda usa `lockForUpdate`. **Repetir o teste de duas requisições simultâneas no MySQL da homologação** (SQLite ignora `FOR UPDATE`; o teste local só fixa a ordem).
- **REV8-08:** `Company::updating` lança se o CNPJ ficou sujo (imutável por qualquer caminho).
- **REV8-09 (decisão do diretor):** aceito como está: credencial em flash criptografado; recuperação por "Redefinir senha". Sem código.

## Aceite do M6b e do M6 (02/12/2026)

**M6b aceito pelo diretor de TI.** Revisão: aprovado com correções (0 alta, 2 médias, 7 baixas), REV8-01..08 corrigidas e REV8-09 aceito (ver `M06b-revisao.md`). **M6 concluído** (sem alertas por e-mail e sem CSV novo, pausados por Jef). SPEC atualizada (`users`, `purchases`, roadmap).

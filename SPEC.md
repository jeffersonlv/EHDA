# EHDA — Especificação do sistema

Versão de 02/01/2027 (pente fino de memórias e docs; a versão anterior era de 10/12/2026). Regras de negócio e decisões: `docs/visao-geral.md` e `docs/decisoes/` (ADRs). Referência visual: `design/prototipo/EHDA-prototipo-navegavel.html` e `design/canvas/`.

## 1. Visão geral

SaaS multi-empresa para empresas que vendem a órgãos públicos por licitação. A empresa cadastra órgãos e editais, acompanha a sessão e o resultado, cota preços com fornecedores, simula se a negociação compensa e, quando vence, registra o pós-venda: nota de empenho → compra no fornecedor → nota fiscal → margem tributada.

## 2. Papéis

| Termo | Quem é | No código |
|---|---|---|
| Administrador da plataforma | Dono do EHDA | `User` com `is_platform_admin = true`, `company_id` nulo |
| Empresa | Cliente do EHDA (tenant) | `Company` |
| Usuário da empresa | Pessoa que usa o painel | `User` com `role_id` de um perfil da empresa (ADR-0012) |

Permissões (ADR-0012): a empresa cria perfis; cada perfil tem permissões por módulo com as ações Ver, Criar, Editar, Excluir e Exportar; cada usuário pode ter ajustes individuais (permitir/negar) que sobrescrevem o perfil. O perfil Admin do sistema tem acesso total e só ele gerencia perfis, usuários e permissões.

## 3. Arquitetura

Igual ao Photo Party (ADR-0002, 0003, 0014): Laravel 13 monolito, MySQL, Blade + Alpine.js (`@alpinejs/csp`) + Tailwind 3, Vite com build no CI, fila `database` pelo cron, storage local privado por empresa, SMTP do Hostinger, nenhum serviço externo além das exceções aceitas por ADR: Web Push de sessão (ADR-0021, serviços de push dos navegadores) e a API pública do PNCP (ADR-0023, consultada só pelo coletor do cron).

- **Planos e assinatura (A04a, no main):** planos Silver, Gold, Diamond e IA com limites de usuários, arquivos e e-mail (ADR-0017). Assinatura manual, com vencimento e 10 dias de carência antes da suspensão. Revisão em `docs/modulos/A04a-revisao.md`.
- **MCP (A04c, no main):** `POST /mcp` com token pessoal ou token OAuth; leitura, escrita em duas etapas (prévia e `confirm_action`), margens do pós-venda e resumo do painel. Bloqueio por plano, carência, suspensão e acesso de suporte; auditoria de cada chamada. Ver `docs/modulos/A04c-mcp.md`, `A04c-revisao.md` e ADR-0019.
- **OAuth do MCP (A07, no main):** registro dinâmico de cliente (RFC 7591), metadados de descoberta, consentimento do Admin da empresa, troca de código com PKCE S256, refresh com rotação. Token de acesso de 60 minutos; refresh de 30 dias. Escopos `mcp:read` e `mcp:write`. ADR-0020.
- **Stripe (A04b):** pausado de propósito, último módulo a ser implementado (ADR-0018). Até lá, plano e assinatura são manuais.

## 4. Modelo de dados

Nomes em inglês. Toda tabela de empresa tem `company_id` + trait `BelongsToCompany`. Chaves públicas UUID v4. Valores monetários em `decimal(14,2)`; percentuais em `decimal(5,2)`.

| Tabela | Campos principais | Observação |
|---|---|---|
| `companies` | id, uuid, name, legal_name, cnpj, phone, phone_is_whatsapp, settings (JSON: fuso, tributo padrão, dias de alerta) | Tenant; telefone opcional com caixa WhatsApp (A05) |
| `users` | id, uuid, company_id (nulo = admin da plataforma), role_id (nulo para admin da plataforma), is_platform_admin, name, email, phone, phone_is_whatsapp, password, must_change_password, temporary_password_expires_at, password_changed_at, active, last_login_at | Telefone opcional com caixa WhatsApp (A05). Senha provisória sem e-mail (M6b): mostrada uma vez, 7 dias, troca obrigatória |
| `roles` | id, uuid, company_id, name, description, is_system_admin | Perfis da empresa; Admin, Gestor, Operador criados por padrão (ADR-0012) |
| `role_permissions` | role_id, module, action | `action` ∈ view, create, update, delete, export |
| `user_permission_overrides` | user_id, module, action, effect (`allow`, `deny`) | Ajuste individual sobre o perfil |
| `public_bodies` | id, uuid, company_id, name, cnpj, sphere, power, state, city, address, phone, email, responsible_name, responsible_contact, purchase_portal, notes | Órgão público: nome obrigatório; dados complementares opcionais (CNPJ só avisa, nunca bloqueia). UASG fica no edital (A01) |
| `segments` | id, uuid, company_id, name | |
| `products` | id, uuid, company_id, segment_id, name, type (`product`, `service`), unit, description, specification | Termo de referência |
| `suppliers` | id, uuid, company_id, name, legal_name, cnpj, active | |
| `supplier_contacts` | id, uuid, company_id, supplier_id, name, phone, mobile, mobile_is_whatsapp, email, is_primary | 1:N (ADR-0005); link `wa.me` no celular, só com a caixa "Este número é WhatsApp" marcada e número válido (A05) |
| `product_supplier` | product_id, supplier_id | N:M |
| `quotes` | id, uuid, company_id, number (ORC-NNNN por empresa), supplier_id, supplier_contact_id, product_id, tender_item_id (nulo), requested_by, answered_by, requested_at (data), reference_quantity, unit, target_price, target_lead_time_days, target_freight, status (`awaiting`, `answered`), price, lead_time_days, freight, tax_pct, valid_until, answered_at (data), response_days, datasheet_path, datasheet_original_name, datasheet_size | ADR-0008; um orçamento por fornecedor; PDF na cota única da empresa |
| `price_simulations` | id, uuid, company_id, title, product_id, quote_id (nulo), tender_item_id (nulo), quantity, cost, tax_pct, freight (por unidade), margin_pct, reference_price, final_price (teto ao centavo), net_margin (R$ por unidade), worth_it, calculation_version, created_by, updated_by | ADR-0007; servidor recalcula ao salvar |
| `tenders` | id, uuid, company_id, public_body_id, created_by, number, object, portal, session_at (UTC), clarification, status (derivado dos itens: `scheduled`, `pending`, `won`, `partially_won`, `lost`), status_pending | Edital (ADR-0004, 0010) |
| `tender_items` | id, uuid, company_id, tender_id, number, product_id, unit, quantity (decimal 14,3), result (`pending`, `won`, `lost`, `disqualified`, `ineligible`, `challenged`), position, awarded_unit_price, awarded_total, result_informed_at, result_informed_by, reference_price (nulo) | Resultado por item (ADR-0010) |
| `documents` | id, uuid, company_id, tender_id (nulo = geral), type, name, original_name, path, size, valid_until | ADR-0006; só PDF até 10 MB; tipos em `DocumentType` |
| `document_tender` | document_id, tender_id, company_id | Documentos gerais anexados a editais (ADR-0006) |
| `commitment_notes` | id, uuid, company_id, tender_id, number (único por edital), issued_at, amount (soma dos itens, gravada pelo servidor), created_by, updated_by | Nota de empenho (edital com ao menos um item vencido); vários por edital (M5 P5) |
| `commitment_note_items` | id, uuid, company_id, commitment_note_id, tender_item_id, quantity, unit_price | Só itens `won` do mesmo edital (ADR-0010); soma das quantidades de todos os empenhos ≤ vencida; total do item calculado, não gravado |
| `purchases` | id, uuid, company_id, commitment_note_item_id (único), supplier_id, quote_id, purchased_at, unit_cost, freight (total), delivery_days, delivery_due_at, estimated_tax_pct, received_at, received_by, created_by, updated_by | Compra por item de empenho (M5b; recebimento no M6a); produto comprado e margens calculados na leitura, não gravados; só com Margens |
| `invoices` | id, uuid, company_id, commitment_note_id (único), number, issued_at, created_by, updated_by | Nota fiscal por empenho (A03a); margem tributada calculada na leitura |
| `audit_logs` | id, user_id, company_id, action, subject_type, subject_id, meta (JSON), ip, created_at | OWASP A09 |
| `legal_acceptances` | id, uuid, company_id, user_id, version, accepted_at, ip | Aceite dos termos, um por usuário e versão, somente inclusão (ADR-0026) |
| `plan_prices` | ver migration | Preços por plano e ciclo, editáveis pelo admin da plataforma (A04a) |
| `subscriptions` | ver migration | Plano da empresa (manual até o A04b); estados incluindo `past_due` e suspensão (A04a) |
| `subscription_events` | ver migration | Histórico de assinaturas, somente inclusão; base do MRR (A06) |
| `mcp_tokens` | ver migration | Token pessoal ou OAuth por usuário e empresa; guarda só o hash do token e do refresh; `ability` (`read` ou `write`), `audience`, `expires_at`, `revoked_at`, `oauth_client_id` (A04c, A07) |
| `oauth_clients` | ver migration | Clientes registrados por DCR; público, sem segredo; redirect_uris exatos (A07) |
| `oauth_auth_codes` | ver migration | Códigos de uso único, 60 segundos, com PKCE e `resource`; guarda o hash do código (A07) |
| `platform_payments` | ver migration | Recebimentos da plataforma para o financeiro do admin (A06) |
| `platform_expenses` | ver migration | Saídas da plataforma (A06) |
| `platform_tax_rules` | ver migration | Alíquotas de imposto da plataforma, com vigência (A06) |
| `support_tickets`, `support_ticket_messages` | ver migration | Chamados de suporte e a conversa (ADR-0028) |
| `finance_snapshots` | ver migration | Fotografia mensal do financeiro, gerada no dia 1 (A06) |

## 5. Regras de negócio no servidor

- Status do edital: `scheduled` (antes da sessão) → na data/hora da sessão, job marca `status_pending = true` → usuário informa `won`, `lost`, `disqualified`, `ineligible` ou `challenged` (ADR-0004).
- Resultado informado por item; status do edital derivado dos itens; pós-venda liberado com ao menos um item `won` (ADR-0010).
- Permissão efetiva = ajuste individual, senão perfil; Admin do sistema tem tudo; último Admin ativo protegido; recurso de outra empresa → 404, sem permissão → 403 (ADR-0003, 0012).
- Documento geral pode ser anexado a vários editais; alerta quando vence antes da sessão (ADR-0006).
- Calculadora: `final_price = (cost + freight) / (1 − tax_pct − margin_pct)`; veredito só com `reference_price`; `tax_pct + margin_pct ≥ 100%` é erro de validação; valor final arredondado para cima ao centavo (ADR-0007, M4 P3).
- Plano define o que a empresa pode usar (A04a). Dentro da carência de 10 dias, exportações e o MCP ficam bloqueados. Suspensão bloqueia o acesso. Só o admin da plataforma sobe plano; a empresa com assinatura Stripe passa a ser cobrada pelo Stripe (quando o A04b existir).
- MCP (A04c, A07): token sem permissão de escrita não vê nem chama as ferramentas de escrita. Escrita em duas etapas: a prévia vale 10 minutos, é de uso único e só o mesmo token e o mesmo usuário podem confirmá-la. Nenhuma ferramenta recebe `company_id`. Token OAuth só vale para o recurso do próprio servidor (audience, RFC 8707).
- OAuth (A07): PKCE S256 obrigatório; código de uso único; `redirect_uri` exato; reuso de código revoga o token que ele emitiu. Só o Admin da empresa autoriza, e a tela de consentimento confere de novo no POST.
- Financeiro da plataforma (A06): acesso só para o admin da plataforma, com valores em centavos inteiros, sem ponto flutuante.
- Termos de uso (ADR-0026): usuário de empresa sem o aceite da versão atual só chega aos textos, à troca de senha e à saída. O acesso de suporte não aceita pelo usuário.
- O front só exibe; o servidor valida e decide.

## 6. Interface

- Telas e textos do protótipo (`design/`), em português do Brasil com arquivos de tradução.
- Responsiva sem perda de informação (ADR-0009): 390 / 768 / 1440 px, tabelas viram cards no celular, menu vira barra superior + navegação inferior, alvos de 44 px, margens 32/24/16 px.
- Cor principal verde `#006437` (M7 aceito, ADR-0011). Usar tokens (Tailwind `theme.extend.colors.brand`) para manter a cor em um lugar só.
- Fontes locais (Inter e Space Grotesk, licença OFL), sem Google Fonts.

## 7. Segurança (OWASP Top 10:2025)

Mesmo checklist do Photo Party (`SPEC.md` seção 14 dele), adaptado: isolamento por empresa (ADR-0003), CSRF, policies em toda rota, headers de segurança (CSP `self`, HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`), throttle no login, senha forte, sessão segura, uploads de PDF validados por `finfo` + tamanho + nome UUID, `APP_DEBUG=false`, `audit_logs`, páginas de erro genéricas, `composer audit`/`npm audit`.

## 8. Roadmap

Um módulo por vez, pelo fluxo do ADR-0015. Plano detalhado de cada módulo em `docs/modulos/`.

| Módulo | Conteúdo | Depende de | Situação |
|---|---|---|---|
| M0 Fundação | Laravel 13, auth (login, recuperar senha), empresas e usuários, `BelongsToCompany` + testes de isolamento, **motor de permissões (perfis, permissões por módulo, ajustes individuais) e perfis padrão**, headers de segurança, auditoria, layout base responsivo, tokens de cor, CI, deploy | ADR-0002, 0003, 0012, 0014 | **Aceito e no main** |
| M1 Cadastros | Órgãos, segmentos, produtos/serviços, fornecedores + contatos, documentos gerais | ADR-0005, 0006, 0013 | **No main** (revisões em `docs/modulos/M01-revisao.md`) |
| M2 Editais | Cadastro, itens, documentos do edital, esclarecimentos, job de status automático, fila de pendentes | ADR-0004, 0013 | **No main** (revisão em `docs/modulos/M02-revisao.md`) |
| M3 Orçamentos | Solicitar, devolutiva com PDF, comparativo por produto | ADR-0008 | **No main** (revisão em `docs/modulos/M03-revisao.md`) |
| M4 Calculadora | Simulação com a fórmula visível, salvar, partir de orçamento | ADR-0007 | **No main** (revisão em `docs/modulos/M04-revisao.md`) |
| Avisos de sessão (Web Push) | Aviso no navegador antes da sessão do edital, com configuração VAPID | ADR-0021 | **No main** |
| Painel de faturamento | Análises de faturamento dentro do painel, com filtros recolhíveis | ADR-0022 | **No main** |
| A08 Licitações abertas (PNCP) | Coletor do PNCP (cron a cada minuto), busca e detalhe, comparação de itens sob demanda, importação para edital, ativação por empresa (`company_module_activations`) e painel `/admin/pncp` | ADR-0023, 0024, 0025; `docs/modulos/A08-licitacoes-abertas.md` | **Em produção (coletor) e no main**; falta revisão final |
| Termos de uso e privacidade com aceite (ADR-0026), módulos liberados por empresa pelo painel da plataforma (ADR-0027), chamados de suporte (ADR-0028), login em duas etapas opcional (ADR-0029), Kanban da empresa como módulo adicional (ADR-0030) e dashboard modular e personalizável (ADR-0031) | Cada um tem ADR próprio em `docs/decisoes/` | **No main** (ADR aceitos; conferir cada um no README de decisões) |
| Tributo padrão da empresa (ADR-0013, M6 P8) | `Company::defaultTaxPct()`; sugerido na compra quando o item não tem simulação | **No main (02/01/2027)** |
| Kanban da empresa | Quadros (abertos ou privados), colunas, cartões com prazo, prioridade, responsáveis e subtarefas, arrastar e soltar e histórico. Módulo adicional, desligado por padrão | ADR-0030 | **Implementado (02/01/2027)**; aguarda publicação |
| M5 Resultado e pós-venda | **M5a (aceito):** resultado por item, empenho com itens. **M5b (aceito):** compra por item, margens bruta e calculada, consolidado. NF, margem tributada e CSV entraram no A03 | ADR-0010 | M5a e M5b aceitos em 02/12/2026; NF e CSV no A03 |
| A04 Planos e assinatura | **A04a (no main):** planos, limites, vencimento manual, carência de 10 dias e suspensão. **A04c (no main):** MCP. **A04b (Stripe): pausado**, último módulo | ADR-0017, 0018, 0019 | A04a e A04c no main (09/12/2026); A04b pendente |
| A07 OAuth do MCP | Registro dinâmico, consentimento, PKCE, token e refresh com rotação para o ChatGPT e outros clientes que usam OAuth | ADR-0020; `docs/modulos/A04c-mcp.md` | **No main (commits 9dd18c7 a ffd76d6)** |
| A06 Financeiro da plataforma (09/12/2026) | Só admin da plataforma: MRR a partir do histórico de assinaturas (`subscription_events`, somente inclusão), movimentos, realizado e saídas (`platform_payments`, `platform_expenses`, `platform_tax_rules`), resultado líquido em cascata, fotografia mensal (`finance_snapshots`), atraso e projeção de 12 meses (contratado e base), MRR por plano e ciclo, alerta de e-mail opcional por admin. Pendente: caixa por renovação e reconciliação com o Stripe (A04b) | `docs/modulos/A06-financeiro-admin.md`; `config/finance.php` | **Implementado no main (09/12/2026); caixa por renovação e Stripe pendentes** |
| A05 Link do WhatsApp (09/12/2026) | Caixa "Este número é WhatsApp" nos telefones (contato do fornecedor, usuário e empresa) com link `wa.me` gerado por `WhatsAppLink` a partir dos dígitos | Plano em `docs/modulos/A05-link-whatsapp.md` | **Aceito e no main (09/12/2026)** |
| A03 Retomada (03/12/2026) | NF e margem tributada (R9/R11/R12 com Δ estimado × real), CSV do pós-venda, alertas por e-mail (resumo diário na fila) e anexos do empenho e da NF | ADR-0010, ADR-0012 | Aceito em 03/12/2026 |
| M6 Dashboard e configurações | **M6a (aceito):** painel com 6 cartões e alertas no sistema, entrada numérica brasileira, recebimento da compra. **M6b (aceito):** perfis, usuários com senha provisória, ajustes individuais, empresas da plataforma. Alertas por e-mail entraram no A03 | ADR-0012 | Aceito em 02/12/2026 |
| M7 Identidade visual | Verde no tom do Palmeiras (`#006437`), só a cor, sem escudo nem marca | ADR-0011 | **Aceito em 02/12/2026** |
| M8 Lançamento | Revisão OWASP completa, ZAP baseline, deploy no Hostinger | Todos | — |

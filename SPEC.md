# EHDA — Especificação do sistema

Versão de 27/11/2026. Regras de negócio e decisões: `docs/visao-geral.md` e `docs/decisoes/` (ADRs). Referência visual: `design/prototipo/EHDA-prototipo-navegavel.html` e `design/canvas/`.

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

Igual ao Photo Party (ADR-0002, 0003, 0014): Laravel 13 monolito, MySQL, Blade + Alpine.js (`@alpinejs/csp`) + Tailwind 3, Vite com build no CI, fila `database` pelo cron, storage local privado por empresa, SMTP do Hostinger, nenhum serviço externo.

- **A04c (MCP, fase de leitura):** `POST /mcp` com token pessoal, plano IA, bloqueio por atraso e suspensão, auditoria. Ver `docs/modulos/A04c-mcp.md` e `A04c-revisao.md`. Escrita e financeiro do MCP: próximas etapas.

## 4. Modelo de dados

Nomes em inglês. Toda tabela de empresa tem `company_id` + trait `BelongsToCompany`. Chaves públicas UUID v4. Valores monetários em `decimal(14,2)`; percentuais em `decimal(5,2)`.

| Tabela | Campos principais | Observação |
|---|---|---|
| `companies` | id, uuid, name, legal_name, cnpj, phone, phone_is_whatsapp, settings (JSON: fuso, tributo padrão, dias de alerta) | Tenant; telefone opcional com caixa WhatsApp (A05) |
| `users` | id, uuid, company_id (nulo = admin da plataforma), role_id (nulo para admin da plataforma), is_platform_admin, name, email, phone, phone_is_whatsapp, password, must_change_password, temporary_password_expires_at, password_changed_at, active, last_login_at | Telefone opcional com caixa WhatsApp (A05). Senha provisória sem e-mail (M6b): mostrada uma vez, 7 dias, troca obrigatória |
| `roles` | id, uuid, company_id, name, description, is_system_admin | Perfis da empresa; Admin, Gestor, Operador criados por padrão (ADR-0012) |
| `role_permissions` | role_id, module, action | `action` ∈ view, create, update, delete, export |
| `user_permission_overrides` | user_id, module, action, effect (`allow`, `deny`) | Ajuste individual sobre o perfil |
| `public_bodies` | id, uuid, company_id, name, uasg, buying_unit | Órgão público (ADR-0013: um por UASG, a confirmar) |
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

## 5. Regras de negócio no servidor

- Status do edital: `scheduled` (antes da sessão) → na data/hora da sessão, job marca `status_pending = true` → usuário informa `won`, `lost`, `disqualified`, `ineligible` ou `challenged` (ADR-0004).
- Resultado informado por item; status do edital derivado dos itens; pós-venda liberado com ao menos um item `won` (ADR-0010).
- Permissão efetiva = ajuste individual, senão perfil; Admin do sistema tem tudo; último Admin ativo protegido; recurso de outra empresa → 404, sem permissão → 403 (ADR-0003, 0012).
- Documento geral pode ser anexado a vários editais; alerta quando vence antes da sessão (ADR-0006).
- Calculadora: `final_price = (cost + freight) / (1 − tax_pct − margin_pct)`; veredito só com `reference_price`; `tax_pct + margin_pct ≥ 100%` é erro de validação; valor final arredondado para cima ao centavo (ADR-0007, M4 P3).
- O front só exibe; o servidor valida e decide.

## 6. Interface

- Telas e textos do protótipo (`design/`), em português do Brasil com arquivos de tradução.
- Responsiva sem perda de informação (ADR-0009): 390 / 768 / 1440 px, tabelas viram cards no celular, menu vira barra superior + navegação inferior, alvos de 44 px, margens 32/24/16 px.
- Cor principal hoje azul `#1F4FD1`; troca para o verde do ADR-0011 no Módulo 7. Usar tokens (Tailwind `theme.extend.colors.brand`) para a troca ser em um lugar só.
- Fontes locais (Inter e Space Grotesk, licença OFL), sem Google Fonts.

## 7. Segurança (OWASP Top 10:2025)

Mesmo checklist do Photo Party (`SPEC.md` seção 14 dele), adaptado: isolamento por empresa (ADR-0003), CSRF, policies em toda rota, headers de segurança (CSP `self`, HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`), throttle no login, senha forte, sessão segura, uploads de PDF validados por `finfo` + tamanho + nome UUID, `APP_DEBUG=false`, `audit_logs`, páginas de erro genéricas, `composer audit`/`npm audit`.

## 8. Roadmap

Um módulo por vez, pelo fluxo do ADR-0015. Plano detalhado de cada módulo em `docs/modulos/`.

| Módulo | Conteúdo | Depende de | Situação |
|---|---|---|---|
| M0 Fundação | Laravel 13, auth (login, recuperar senha), empresas e usuários, `BelongsToCompany` + testes de isolamento, **motor de permissões (perfis, permissões por módulo, ajustes individuais) e perfis padrão**, headers de segurança, auditoria, layout base responsivo, tokens de cor, CI, deploy | ADR-0002, 0003, 0012, 0014 | **Planejado** (aguarda ambiente com Packagist) |
| M1 Cadastros | Órgãos, segmentos, produtos/serviços, fornecedores + contatos, documentos gerais | ADR-0005, 0006, 0013 | Após M0 |
| M2 Editais | Cadastro, itens, documentos do edital, esclarecimentos, job de status automático, fila de pendentes | ADR-0004, 0013 | Após M1 |
| M3 Orçamentos | Solicitar, devolutiva com PDF, comparativo por produto | ADR-0008 | Após M2 |
| M4 Calculadora | Simulação com a fórmula visível, salvar, partir de orçamento | ADR-0007 | Após M3 |
| M5 Resultado e pós-venda | **M5a (aceito):** resultado por item, empenho com itens. **M5b (aceito):** compra por item, margens bruta e calculada, consolidado. **Pausado:** NF, margem tributada, CSV | ADR-0010 | M5a e M5b aceitos em 02/12/2026 |
| A06 Financeiro da plataforma (09/12/2026) | Só admin da plataforma: MRR a partir do histórico de assinaturas (`subscription_events`, somente inclusão), movimentos, realizado e saídas (`platform_payments`, `platform_expenses`, `platform_tax_rules`), resultado líquido em cascata, fotografia mensal (`finance_snapshots`), atraso e projeção de 12 meses (contratado e base). Pendente: caixa por renovação, reconciliação com o Stripe (A04b) e alertas por e-mail | `docs/modulos/A06-financeiro-admin.md`; `config/finance.php` | **Implementado no main (09/12/2026); Stripe e e-mail de alertas pendentes** |
| A05 Link do WhatsApp (09/12/2026) | Caixa "Este número é WhatsApp" nos telefones (contato do fornecedor, usuário e empresa) com link `wa.me` gerado por `WhatsAppLink` a partir dos dígitos | Plano em `docs/modulos/A05-link-whatsapp.md` | **Aceito e no main (09/12/2026)** |
| A03 Retomada (03/12/2026) | NF e margem tributada (R9/R11/R12 com Δ estimado × real), CSV do pós-venda, alertas por e-mail (resumo diário na fila) e anexos do empenho e da NF | ADR-0010, ADR-0012 | Aceito em 03/12/2026 |
| M6 Dashboard e configurações | **M6a (aceito):** painel com 6 cartões e alertas no sistema, entrada numérica brasileira, recebimento da compra. **M6b (aceito):** perfis, usuários com senha provisória, ajustes individuais, empresas da plataforma. **Pausado:** alertas por e-mail | ADR-0012 | Aceito em 02/12/2026 |
| M7 Identidade visual | Verde no tom do Palmeiras (`#006437`), só a cor, sem escudo nem marca | ADR-0011 | **Aceito em 02/12/2026** |
| M8 Lançamento | Revisão OWASP completa, ZAP baseline, deploy no Hostinger | Todos | — |

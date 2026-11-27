# EHDA — Especificação do sistema

Versão de 27/11/2026. Regras de negócio e decisões: `docs/visao-geral.md` e `docs/decisoes/` (ADRs). Referência visual: `design/prototipo/EHDA-prototipo-navegavel.html` e `design/canvas/`.

## 1. Visão geral

SaaS multi-empresa para empresas que vendem a órgãos públicos por licitação. A empresa cadastra órgãos e editais, acompanha a sessão e o resultado, cota preços com fornecedores, simula se a negociação compensa e, quando vence, registra o pós-venda: nota de empenho → compra no fornecedor → nota fiscal → margem tributada.

## 2. Papéis

| Termo | Quem é | No código |
|---|---|---|
| Administrador da plataforma | Dono do EHDA | `User` com `role = platform_admin`, `company_id` nulo |
| Empresa | Cliente do EHDA (tenant) | `Company` |
| Usuário da empresa | Pessoa que usa o painel | `User` com `role` da empresa (ADR-0012, ainda proposta: `admin`, `manager`, `operator`) |

## 3. Arquitetura

Igual ao Photo Party (ADR-0002, 0003, 0014): Laravel 13 monolito, MySQL, Blade + Alpine.js (`@alpinejs/csp`) + Tailwind 3, Vite com build no CI, fila `database` pelo cron, storage local privado por empresa, SMTP do Hostinger, nenhum serviço externo.

## 4. Modelo de dados

Nomes em inglês. Toda tabela de empresa tem `company_id` + trait `BelongsToCompany`. Chaves públicas UUID v4. Valores monetários em `decimal(14,2)`; percentuais em `decimal(5,2)`.

| Tabela | Campos principais | Observação |
|---|---|---|
| `companies` | id, uuid, name, legal_name, cnpj, settings (JSON: fuso, tributo padrão, dias de alerta) | Tenant |
| `users` | id, uuid, company_id (nulo = admin da plataforma), name, email, password, role, active, last_login_at | |
| `public_bodies` | id, uuid, company_id, name, uasg, buying_unit | Órgão público (ADR-0013: um por UASG, a confirmar) |
| `segments` | id, uuid, company_id, name | |
| `products` | id, uuid, company_id, segment_id, name, type (`product`, `service`), description, specification | Termo de referência |
| `suppliers` | id, uuid, company_id, name, legal_name, cnpj | |
| `supplier_contacts` | id, uuid, company_id, supplier_id, name, phone, mobile, email, is_primary | 1:N (ADR-0005) |
| `product_supplier` | product_id, supplier_id | N:M |
| `quotes` | id, uuid, company_id, supplier_id, product_id, contact_id, requested_at, status (`awaiting`, `answered`), price, lead_time_days, freight, tax, answered_at, datasheet_path | ADR-0008 (tabela única: proposta) |
| `price_simulations` | id, uuid, company_id, product_id, quote_id (nulo), cost, tax_pct, freight, margin_pct, reference_price, final_price, net_margin, worth_it | ADR-0007 |
| `tenders` | id, uuid, company_id, public_body_id, number, object, portal, session_at, position, clarification, status, status_pending | Edital (ADR-0004) |
| `tender_items` | id, uuid, company_id, tender_id, product_id, unit, quantity | ADR-0010 pode adicionar status por item |
| `documents` | id, uuid, company_id, tender_id (nulo = geral), type, name, path, valid_until | ADR-0006 |
| `commitment_notes` | id, uuid, company_id, tender_id, number, issued_at, amount | Nota de empenho (só edital vencido) |
| `purchases` | id, uuid, company_id, commitment_note_id, supplier_id, quote_id, purchased_at, product_amount, freight, delivery_due_at, margin | |
| `invoices` | id, uuid, company_id, commitment_note_id, number, issued_at, tax_estimated, tax_actual, taxed_margin | |
| `audit_logs` | id, user_id, company_id, action, subject_type, subject_id, meta (JSON), ip, created_at | OWASP A09 |

## 5. Regras de negócio no servidor

- Status do edital: `scheduled` (antes da sessão) → na data/hora da sessão, job marca `status_pending = true` → usuário informa `won`, `lost`, `disqualified`, `ineligible` ou `challenged` (ADR-0004).
- Pós-venda só existe para edital `won` (ADR-0010 define se é por edital ou por item).
- Documento geral pode ser anexado a vários editais; alerta quando vence antes da sessão (ADR-0006).
- Calculadora: `final_price = (cost + freight) / (1 − tax_pct − margin_pct)`; veredito só com `reference_price` (ADR-0007, fórmula a validar).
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
| M0 Fundação | Laravel 13, auth (login, recuperar senha), empresas e usuários, `BelongsToCompany` + testes de isolamento, headers de segurança, auditoria, layout base responsivo (menu lateral / barra + nav inferior), tokens de cor, CI, deploy | ADR-0002, 0003, 0014 | **Em andamento** |
| M1 Cadastros | Órgãos, segmentos, produtos/serviços, fornecedores + contatos, documentos gerais | ADR-0005, 0006; ADR-0013 (UASG, contatos) | Pronto para iniciar após M0 (itens da 0013 a confirmar) |
| M2 Editais | Cadastro, itens, documentos do edital, esclarecimentos, job de status automático, fila de pendentes | ADR-0004; ADR-0013 (Agendado, Objeto, Portal) | Após M1 |
| M3 Orçamentos | Solicitar, devolutiva com PDF, comparativo por produto | ADR-0008 (proposta) | **Bloqueado** até aceitar 0008 |
| M4 Calculadora | Simulação, salvar, partir de orçamento | ADR-0007 (fórmula a validar) | **Bloqueado** até validar fórmula |
| M5 Resultado e pós-venda | Informar resultado, empenho, compra, NF, margem tributada | **ADR-0010** | **Bloqueado** |
| M6 Dashboard e configurações | Indicadores, alertas, usuários e permissões | ADR-0012 (proposta) | Após M2; permissões bloqueadas por 0012 |
| M7 Identidade visual | Verde no tom do Palmeiras | ADR-0011 | Agendado para depois |
| M8 Lançamento | Revisão OWASP completa, ZAP baseline, deploy no Hostinger | Todos | — |

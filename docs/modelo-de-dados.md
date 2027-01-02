# EHDA — Modelo de dados

> **Estado atual (02/01/2027, pente fino):** este arquivo é o modelo original, em português, de 2026-11. Os nomes reais estão em inglês (ver `SPEC.md`, seção 4, e as migrations em `database/migrations/`). A tabela `ROLE` de antes virou `roles`, com permissões em `role_permissions`. Tabelas que existem hoje e não estavam aqui: `company_module_activations`, `company_public_notice_activations`, `public_notice_favorites`, `public_notice_favorite_users`, `dashboard_widgets`, `dashboard_layout_versions`, `kanban_boards`, `kanban_columns`, `kanban_cards`, `kanban_card_assignees`, `kanban_board_members`, `kanban_subtasks`, `kanban_activities`, `legal_acceptances`, `support_tickets`, `support_ticket_messages`, `two_factor_credentials`, `push_subscriptions`, `tender_push_reminders`, `finance_snapshots`, `platform_payments`, `platform_expenses`, `platform_tax_rules`, `subscription_events`, `supplier_catalog_items`, `oauth_clients`, `oauth_auth_codes`, `mcp_tokens`. O PNCP fica em banco separado (`pncp`), fora deste modelo.

Versão inicial (24/11/2026), também desenhada no FigJam. Sujeita às decisões em aberto de `visao-geral.md` (principalmente D1: resultado por item).

> **Nomes oficiais:** a fonte de verdade para tabelas e colunas é a seção 4 da `SPEC.md` (nomes em inglês, ex.: `companies`, `tenders`, `quotes`, `users.role` como string). O diagrama abaixo é a versão conceitual de 24/11/2026, em português, mantida como referência de negócio.

## Notas de modelagem

- **Multi-tenant:** toda tabela de negócio carrega `empresa_id` (no diagrama aparece só nas principais, para não poluir). Isolamento por empresa é obrigatório em todas as consultas.
- **Contatos:** `CONTATO` é 1:N com `FORNECEDOR` (regra R2).
- **Documentos:** `DOCUMENTO.edital_id` nulo = documento geral; preenchido = específico do edital (R3).
- **Status automático:** `EDITAL.status_pendente` é ligado por um job agendado quando `data_hora_sessao` passa (R1).
- **Calculadora:** `SIMULACAO` pode existir sem orçamento; `compensa` guarda o veredito (R4).
- **Pós-venda:** `NOTA_EMPENHO` só existe para edital vencido (R6).

## Diagrama

```mermaid
erDiagram
    EMPRESA ||--o{ USUARIO : tem
    ROLE ||--o{ USUARIO : define
    EMPRESA ||--o{ FORNECEDOR : cadastra
    FORNECEDOR ||--o{ CONTATO : tem
    SEGMENTO ||--o{ PRODUTO : agrupa
    FORNECEDOR ||--o{ FORNECEDOR_PRODUTO : oferece
    PRODUTO ||--o{ FORNECEDOR_PRODUTO : ofertado_por
    FORNECEDOR ||--o{ ORCAMENTO : recebe
    PRODUTO ||--o{ ORCAMENTO : cotado_em
    PRODUTO ||--o{ SIMULACAO : simulado_em
    ORCAMENTO |o..o{ SIMULACAO : base_de
    EMPRESA ||--o{ ORGAO_PUBLICO : atende
    ORGAO_PUBLICO ||--o{ EDITAL : publica
    EDITAL ||--|{ EDITAL_ITEM : contem
    PRODUTO ||--o{ EDITAL_ITEM : atende
    EMPRESA ||--o{ DOCUMENTO : possui
    EDITAL |o..o{ DOCUMENTO : especifico
    EDITAL ||--o| NOTA_EMPENHO : gera_se_venceu
    NOTA_EMPENHO ||--o{ COMPRA : origina
    FORNECEDOR ||--o{ COMPRA : fornece
    ORCAMENTO |o..o{ COMPRA : baseada_em
    NOTA_EMPENHO ||--o{ NOTA_FISCAL : faturada_em

    EMPRESA {
        int id PK
        string nome
        string cnpj UK
    }
    USUARIO {
        int id PK
        int empresa_id FK
        int role_id FK
        string nome
        string email UK
    }
    ROLE {
        int id PK
        string nome
    }
    FORNECEDOR {
        int id PK
        int empresa_id FK
        string nome
        string razao_social
        string cnpj UK
    }
    CONTATO {
        int id PK
        int fornecedor_id FK
        string nome
        string telefone
        string email
        bool principal
    }
    SEGMENTO {
        int id PK
        string nome
    }
    PRODUTO {
        int id PK
        int segmento_id FK
        string nome
        string tipo "produto ou servico"
        text descricao
        text especificacao
    }
    FORNECEDOR_PRODUTO {
        int fornecedor_id PK, FK
        int produto_id PK, FK
    }
    ORCAMENTO {
        int id PK
        int fornecedor_id FK
        int produto_id FK
        date data_solicitacao
        string status "aguardando ou respondido"
        decimal preco
        int prazo_dias
        decimal frete
        decimal tributo
        date data_resposta
        string ficha_tecnica_pdf
    }
    SIMULACAO {
        int id PK
        int produto_id FK
        int orcamento_id FK
        decimal preco
        decimal perc_tributo
        decimal frete
        decimal perc_margem
        decimal margem_liquida
        bool compensa
    }
    ORGAO_PUBLICO {
        int id PK
        int empresa_id FK
        string nome
    }
    EDITAL {
        int id PK
        int orgao_publico_id FK
        string numero
        string uasg
        datetime data_hora_sessao
        int posicao
        text esclarecimento
        string status
        bool status_pendente
    }
    EDITAL_ITEM {
        int id PK
        int edital_id FK
        int produto_id FK
        int quantidade
    }
    DOCUMENTO {
        int id PK
        int empresa_id FK
        int edital_id FK "nulo = geral"
        string tipo
        string arquivo
        date validade
    }
    NOTA_EMPENHO {
        int id PK
        int edital_id FK
        string numero
        date data
        decimal valor
    }
    COMPRA {
        int id PK
        int nota_empenho_id FK
        int fornecedor_id FK
        int orcamento_id FK
        date data_compra
        decimal valor_produto
        decimal valor_frete
        date prazo_entrega
        decimal margem
    }
    NOTA_FISCAL {
        int id PK
        int nota_empenho_id FK
        string numero
        date data_emissao
        decimal tributo_calculado
        decimal tributo_real
        decimal margem_tributada
    }
```

# ADR-0003: Multi-empresa (multi-tenant) com isolamento por empresa_id

- **Status:** Proposta
- **Data:** 2026-11-27

## Contexto

O EHDA atende várias empresas. Os dados de uma empresa (editais, fornecedores, orçamentos, margens) nunca podem aparecer para outra.

## Decisão

Banco único com esquema compartilhado: toda tabela de negócio tem `empresa_id`, e o filtro por empresa é aplicado automaticamente (escopo global no Laravel). Usuário pertence a uma empresa.

## Alternativas consideradas

- Um banco por empresa: isolamento máximo, operação e migrações mais caras.
- Esquema por empresa: meio-termo, mais complexo no Laravel.

## Consequências

- Testes de segurança obrigatórios garantindo que nenhuma consulta vaze dados entre empresas.
- Tabelas globais (ex.: segmentos padrão) precisam ser marcadas explicitamente.

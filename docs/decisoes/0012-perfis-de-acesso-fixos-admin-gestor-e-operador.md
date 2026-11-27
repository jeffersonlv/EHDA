# ADR-0012: Perfis de acesso fixos: Admin, Gestor e Operador

- **Status:** Proposta
- **Data:** 2026-11-27

## Contexto

O sistema tem usuários com responsabilidades diferentes (configurar a empresa, aprovar, operar o dia a dia).

## Decisão

Três perfis fixos nesta versão, com a matriz de permissões da tela de Configurações:
- Admin: tudo, inclusive usuários e dados da empresa.
- Gestor: tudo da operação, sem gerenciar usuários.
- Operador: operação do dia a dia; pós-venda e documentações gerais só leitura; sem acesso a margens.

## Alternativas consideradas

- Perfis configuráveis pelo cliente: mais flexível, mais caro de construir e testar; pode vir depois.

## Consequências

- As permissões são verificadas no back-end (não basta esconder botões).
- Testes de segurança cobrem cada perfil.

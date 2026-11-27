# ADR-0012: Perfis da empresa e permissões por módulo, com ajuste individual

- **Status:** Aceita
- **Data:** 2026-11-27 (aceita por Jef; substitui a proposta de perfis fixos)

## Contexto

Cada empresa organiza a equipe de um jeito. Ela precisa definir os próprios perfis e ainda ajustar o acesso de uma pessoa específica sem criar um perfil só para ela.

## Decisão

**Perfis**
- A empresa cria os próprios perfis (`roles`: nome, descrição), isolados por empresa (ADR-0003).
- Toda empresa nova começa com três perfis padrão editáveis: **Admin**, **Gestor** e **Operador**.
- O perfil **Admin** é do sistema (`is_system_admin`): acesso total, não pode ser editado nem excluído. A empresa precisa ter sempre ao menos um usuário Admin ativo (o sistema impede remover, desativar ou rebaixar o último).
- Cada usuário tem exatamente um perfil.

**Permissões**
- Por **módulo**, com cinco ações: **Ver, Criar, Editar, Excluir, Exportar**.
- Módulos: Editais; Resultado e pós-venda; Órgãos públicos; Fornecedores; Produtos e segmentos; Orçamentos; Calculadora; Documentações; Margens e valores financeiros (só Ver e Exportar).
- Qualquer ação implica **Ver** no mesmo módulo (o sistema liga o Ver automaticamente).
- Sem "Ver" no módulo, o item some do menu e as rotas respondem 403. Sem "Margens e valores financeiros", margens e valores de compra ficam ocultos em todas as telas e exportações.

**Ajuste individual**
- Por usuário, módulo e ação, com três estados: **Herdar do perfil**, **Permitir**, **Negar**. O ajuste sobrescreve o perfil nos dois sentidos.
- Permissão efetiva = ajuste individual, se existir; senão, a do perfil. Admin do sistema ignora ajustes (sempre total).

**Gestão**
- Só usuários com o perfil Admin gerenciam perfis, usuários e permissões (módulo de Configurações, fora da matriz).
- Toda mudança de perfil, permissão ou ajuste individual vai para `audit_logs` com quem, quando e o antes/depois.

## Alternativas consideradas

- Perfis fixos com permissões fixas: pouco flexível. Rejeitada.
- Perfis fixos com permissões editáveis: rejeitada a favor de perfis criados pela empresa.
- Níveis Ver/Criar-editar/Excluir ou Nenhum/Leitura/Total: menos granulares. Rejeitadas a favor das cinco ações.

## Consequências

- Tabelas `roles`, `role_permissions` (role, module, action) e `user_permission_overrides` (user, module, action, effect `allow`/`deny`); `users.role_id` (SPEC seção 4).
- A checagem é sempre no servidor: policies e Gates consultam a permissão efetiva (com cache por requisição). Esconder botão não é controle de acesso.
- Regra de 404 entre empresas (ADR-0003) continua valendo antes da checagem de permissão: recurso de outra empresa → 404; recurso da própria empresa sem permissão → 403.
- Testes: matriz de permissões por módulo e ação, ajuste permitir/negar sobre o perfil, último Admin protegido, perfil de outra empresa invisível, exportação respeitando "Margens".
- O motor de permissões entra no M0; as telas de gestão no M6.

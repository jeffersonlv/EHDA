# ADR-0019: MCP com token pessoal e escrita em duas etapas

- **Status:** Aceita
- **Data:** 2026-12-07 (decisão de Jef no item 11 do A04; entregue no A04c)

## Contexto

O cliente quer usar a própria IA (Claude, ChatGPT) com os dados do EHDA. O EHDA não tem chave de IA própria e não deve pagar tokens de terceiros. O custo dos tokens fica com a assinatura de IA do cliente.

## Decisão

- **Opção (a):** o EHDA expõe um servidor MCP em `/mcp`, e a IA do cliente se conecta. Nenhuma chamada de IA sai do nosso servidor.
- **Token pessoal**, criado só pelo Admin da empresa. Ele age com as permissões atuais do usuário dono, lidas a cada chamada (ADR-0012). Rebaixar ou desativar o usuário tira a força do token na hora.
- **A credencial define a empresa.** Nenhuma ferramenta aceita `company_id`. Consulta a dado de outra empresa dá 404, como na web (ADR-0003).
- **Token guardado só como hash**, mostrado uma vez, com prefixo, validade, revogação e último uso. Vai no cabeçalho `Authorization`, nunca na URL. O admin da plataforma não cria nem vê tokens de clientes.
- **Somente leitura por padrão.** A escrita é opção explícita e feita em duas etapas: a ferramenta devolve a prévia e só grava numa segunda chamada de confirmação.
- **Nunca pelo MCP:** apagar, mexer em usuários, perfis, permissões, plano, anexos ou enviar e-mail.
- **Bloqueado durante o atraso** de pagamento (ADR-0017).

## Alternativas consideradas

- **Relatórios gerados pelo servidor com chave de IA nossa (opção b):** fora do escopo. O custo recairia sobre o EHDA e exigiria teto de uso.
- **OAuth desde o início:** adiado. O token pessoal atende clientes que configuram a IA sozinhos. O ChatGPT exige OAuth 2.1; isso é o A07.
- **Provedor externo de autenticação:** rejeitado, pela ADR-0014 (sem serviços externos).

## Consequências

- Testes de isolamento entre empresas (404 e nunca 403) e de token sem permissão.
- O ChatGPT só se conecta com OAuth (A07, em andamento). Por isso o token pessoal sozinho não basta para ele.

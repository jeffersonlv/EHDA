# A04c — Revisão (MCP, fase de leitura)

**Data:** 09/12/2026 · **Escopo entregue:** token pessoal, endpoint `POST /mcp` (JSON-RPC), 6 ferramentas de leitura (`ping`, `list_tenders`, `get_tender`, `list_suppliers`, `list_pending_quotes`, `simulate_price`), tela "Conectar minha IA" com guia, exemplos e teste de conexão, auditoria e limites.

**Fora desta entrega (planejado):** ferramentas de escrita em duas etapas; ferramentas financeiras do pós-venda (margem por item e consolidada); OAuth; resumo do painel como ferramenta própria.

## Achados corrigidos durante a implementação

1. **Paginação pulava uma linha entre páginas** (`forPage($page, $size + 1)` deslocava a página 2). Corrigido com `offset/limit`. Coberto por teste (55 fornecedores, páginas 1 e 2).
2. **Token sem `company_id` na gravação.** Corrigido: a empresa do token é a do usuário, e o teste de isolamento cobre dois tokens.
3. **Inventários de rota** (isolamento, arquitetura, acesso de suporte) não conheciam as rotas novas. Ajustados: 4 rotas de Configurações (`settings.mcp.*`), `mcp.revoke` com token de cada empresa, e a rota `mcp` classificada como negada no acesso de suporte (o endpoint não tem sessão; o bloqueio é feito por `McpAccess`).

## Verificação

- Suíte completa: 1743 testes verdes (22 novos em `tests/Feature/Mcp/`). Pint limpo.
- JavaScript: 194 testes verdes. `public/build` reconstruído (classes novas do Tailwind).

## Regras de segurança conferidas

- Token só por cabeçalho `Authorization`; `?token=` é recusado (teste).
- Só o SHA-256 do token é gravado; o token em claro aparece uma vez, por sessão criptografada (teste).
- Plano sem IA, atraso (10 dias), suspensão, token revogado/expirado, usuário inativo e acesso de suporte aberto: recusados com causa (testes).
- Permissão checada a cada chamada; rebaixar o perfil derruba o acesso na chamada seguinte (teste).
- Nenhuma ferramenta recebe `company_id` (teste de esquema).
- Texto de cadastro volta como dado, com aviso; injeção em nome de fornecedor não altera nada (teste).
- Página máxima de 50, limite por minuto (60) e por 24 h (500) por token (testes).
- Auditoria de cada chamada: `meta.via = mcp`, ferramenta, argumentos resumidos, linhas, IP; sem token (teste).

## Pendências conhecidas

- O guia do Claude Desktop usa `npx mcp-remote` (configuração por arquivo). Não conferi se a tela de conectores atual do Claude aceita token direto. O guia do ChatGPT não foi incluído: depende de OAuth.
- Revisão feita pelo próprio agente desta thread, não por agentes separados (QA, segurança e código), para conter custo. Itens conferidos estão acima.

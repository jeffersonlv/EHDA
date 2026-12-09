# A04c — Revisão (MCP, fase de leitura)

**Data:** 09/12/2026 · **Escopo entregue:** token pessoal, endpoint `POST /mcp` (JSON-RPC), 6 ferramentas de leitura (`ping`, `list_tenders`, `get_tender`, `list_suppliers`, `list_pending_quotes`, `simulate_price`), tela "Conectar minha IA" com guia, exemplos e teste de conexão, auditoria e limites.

## Fase 2 (09/12/2026, mesma data)

- Escrita em duas etapas: `create_supplier`, `add_supplier_contact`, `answer_quote`, `create_commitment_note`. A primeira chamada só valida e devolve a prévia; `confirm_action` grava uma única vez, para o mesmo token e usuário, em até 10 minutos, com a permissão rechecada na hora.
- Token com permissão de escrita é opção explícita na criação (padrão: somente leitura). Token de leitura não vê as ferramentas de escrita e não consegue chamá-las.
- Ferramentas financeiras: `post_sale_margins` (exige pós-venda e financeiro). Resumo do painel: `dashboard_summary`, que reusa `DashboardData`, sem regra nova.
- OAuth ficou de fora: precisa de servidor de autorização e fluxo de consentimento, que pede infraestrutura maior que o Hostinger compartilhado oferece hoje.

Achados da fase 2 corrigidos:
1. CNPJ com máscara driblava a checagem de duplicidade. Agora é normalizado antes da regra.
2. Preview confirmada por outro token ou outro usuário é recusada com a mesma mensagem de "não existe".

Responsividade: `Conectar minha IA` verificada em 390, 768 e 1440 px no servidor local com dados de demonstração. Sem rolagem horizontal da página nos três tamanhos. A aba de navegação rola sozinha em celular, como nas demais telas.

## Fora desta entrega (planejado)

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

- Guia do Claude Desktop conferido em 09/12/2026 na documentação oficial (claude.com, Add a connector that isn't in the directory): conector personalizado por URL, autenticação Sem login e cabeçalho `authorization` com `Bearer <token>`. Esse cabeçalho é beta e só aparece para algumas contas; a alternativa com `mcp-remote` continua no guia. O guia do ChatGPT não foi incluído: depende de OAuth.
- Testes da fase 2 cobrem: prévia sem gravar, confirmação única, token de outro usuário ou outro token, permissão rechecada, isolamento de empresa em cada escrita, item de outro edital recusado, margem só com as duas permissões.
- Revisão feita pelo próprio agente desta thread, não por agentes separados (QA, segurança e código), para conter custo. Itens conferidos estão acima.

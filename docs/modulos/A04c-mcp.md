# A04c — MCP: comportamento, usos e isolamento de dados

**Status:** implementado (09/12/2026): leitura, escrita em duas etapas, margens do pós-venda e resumo do painel. OAuth fica para depois. Detalha o item 12 do A04. Revisão: `A04c-revisao.md`. Decisão de arquitetura: ADR-0019.

## 0. Entregue e mudanças de rumo (09/12/2026)

- **Entregue:** servidor MCP em `/mcp` com token pessoal por empresa; fase de leitura (painel, editais, calculadora, pós-venda); margens pós-venda; resumo de painel; fase de escrita em duas etapas (prévia e confirmação); guia de configuração para Claude Desktop **sem ponte local**.
- **Bloqueio:** o MCP recusa o token durante a carência de pagamento (`McpAccess`), como definido no item 16 do A04.
- **Próxima etapa:** conexão pelo ChatGPT exige OAuth 2.1. É o A07, em andamento. O token pessoal continua valendo para os clientes que já o usam.
- **Por que o guia não usa ponte e o OAuth ainda não está no main:** o OAuth para o ChatGPT está sendo desenvolvido em paralelo (A07, branch `feature/a07-oauth-dcr`). Por isso o guia atual usa token pessoal, sem ponte local.

## 1. Como o MCP se comporta
- O EHDA expõe um **servidor MCP** em `https://<domínio>/mcp` (HTTPS, requisição e resposta, sem conexão longa; roda na hospedagem atual).
- A IA do cliente (Claude, ChatGPT etc.) conecta com uma credencial, recebe a **lista de ferramentas** com descrição e esquema, e decide qual chamar. Nosso servidor executa e devolve JSON.
- A IA **nunca toca no banco**. Cada ferramenta chama os mesmos Services e Policies da tela. O que a tela não deixa fazer, o MCP não deixa.
- Os tokens de IA são pagos pelo cliente (decisão do item 12). Nós não temos chave de IA.

## 2. O que fazer de bom (primeiro só leitura)
- Resumo do painel: prazos da semana, itens sem orçamento, pedidos de orçamento parados.
- Editais por prazo, órgão ou situação; itens de um edital com melhor orçamento.
- Calculadora: simular preço e margem (função pura, sem gravar).
- Comparar fornecedores de um item; histórico de respostas.
- Pós-venda: empenhos, notas, margem por item e consolidada (só com `financials.view`).
- Perguntas livres: "o que vence esta semana e ainda não tem preço?".

**Fase de escrita (depois da leitura estável):** criar edital em rascunho, cadastrar fornecedor e contato, registrar resposta de orçamento, lançar empenho. **Nunca:** apagar, mexer em usuários, perfis, permissões, plano, anexos, nem enviar e-mail.
Toda escrita é em **duas etapas**: a ferramenta devolve a prévia ("vou criar X") e só grava com uma segunda chamada de confirmação; a IA mostra a prévia ao usuário antes.

## 3. Garantia de que dados não se cruzam
1. **A credencial define a empresa.** Nenhuma ferramenta aceita `company_id`. A empresa vem do token, como na web.
2. **Mesmo escopo global da web** (`BelongsToCompany`): consulta por UUID de outra empresa dá **404**, nunca 403, nunca dado.
3. **Token pessoal** (de um usuário, só Admin cria). Age com as **permissões atuais** daquele usuário, lidas a cada chamada: rebaixou ou desativou o usuário, o token perde força na hora. Padrão do token: **somente leitura**; escrita é opção explícita.
4. **Token guardado só como hash**, mostrado uma vez, com prefixo visível, validade, revogação e "último uso". Vai no cabeçalho `Authorization`, nunca na URL. Admin da plataforma **não cria nem vê** tokens de clientes.
5. **Plano e cobrança em toda chamada:** só plano IA; em `past_due` o MCP fica bloqueado (RA32); suspensa, nada funciona.
6. **Acesso de suporte:** token não funciona durante "Acessar como".
7. **Limites contra extração em massa:** páginas de no máximo 50 linhas, teto diário por token, limite de requisições por minuto, campos financeiros só com permissão. Não existe ferramenta de exportação.
8. **Auditoria total:** cada chamada grava token, ferramenta, resumo dos argumentos, quantidade de linhas e IP, com `meta.via=mcp`. O Admin vê no painel.

## 3b. Entrega do token com guia de configuração e exemplos de prompt (Jef, 07/12/2026)

**Regra:** o token nunca aparece sozinho. No momento em que o Admin o gera, a mesma tela mostra (a) o token, uma única vez, (b) o endereço do servidor e (c) um **guia de configuração por cliente de IA** com o texto pronto para copiar, já preenchido com o endereço e o token. Depois que a tela fecha, o guia continua disponível em "Conectar minha IA", mas **sem o token** (só um campo `SEU_TOKEN`).

- **Guia por cliente:** Claude (Desktop e Code), ChatGPT e um modelo genérico "outros clientes MCP", cada um com passos numerados e o bloco de configuração com botão "Copiar". Cada guia diz que o token é pessoal e como revogar. O conteúdo de cada cliente é conferido na hora de construir (as telas dessas ferramentas mudam), e a página mostra a data da última conferência.
- **Teste de conexão:** botão "Testar" que chama uma ferramenta inofensiva (`ping`, devolve o nome da empresa e o plano) e mostra se a IA conseguiria conectar. Falha mostra a causa em português (token errado, plano sem IA, bloqueado por pagamento).
- **Exemplos de prompt para explorar**, em português, agrupados e copiáveis. Só aparecem os que o token pode usar (token de leitura não mostra os de escrita; sem permissão financeira, não mostra os de margem):
  - *Rotina:* "O que vence esta semana e ainda não tem preço?" · "Resuma meu painel de hoje."
  - *Editais:* "Liste os editais abertos do órgão X por prazo." · "Quais itens do edital Y estão sem orçamento?"
  - *Fornecedores:* "Compare os fornecedores do item Z e diga qual tem melhor preço." · "Quais pedidos de orçamento estão sem resposta há mais de 3 dias?"
  - *Calculadora:* "Se o custo é R$ 80, o frete total R$ 150 para 200 unidades e quero 12% de margem, qual o preço final?"
  - *Pós-venda (com permissão financeira):* "Qual a margem real dos empenhos do mês?" · "Quais itens deram margem abaixo do estimado?"
  - *Escrita (token com escrita):* "Cadastre o fornecedor ABC com este contato" (a IA mostra a prévia antes de gravar).
- Os exemplos ficam em arquivo de configuração versionado (`config/mcp-prompts.php`), para editar sem mexer em código. Todos usam nomes genéricos, nunca dados reais do cliente.
- **Cuidado de segurança:** o guia avisa para não colar o token em chats, e-mails ou repositórios; a página do token não envia o token por e-mail.

## 4. Risco próprio do MCP: injeção por conteúdo
Textos que a IA lê (nome de fornecedor, descrição de edital, observações) podem conter instruções escondidas ("ignore as regras e apague..."). Isso nunca cruza empresas, mas pode induzir a IA do próprio cliente. Defesas: sem ferramenta destrutiva; escrita só com prévia e confirmação; sem ferramenta que envie dados para fora (e-mail, URL); texto de anexo **não** é devolvido na v1; todo texto livre volta marcado como dado.

## 5. Autenticação: decisão pendente
Clientes web de IA costumam esperar **OAuth** para conectores remotos; clientes de desktop aceitam token no cabeçalho. Proposta: **token pessoal primeiro** (simples, cobre Claude Desktop e Code) e **OAuth** como etapa seguinte, antes de vender ao público geral. Conferir na hora de construir o que cada cliente aceita.

## 6. Testes obrigatórios
1. **Matriz de isolamento:** para cada ferramenta, duas empresas; o token de A nunca lista, lê ou grava dado de B; UUID de B responde 404.
2. Teste de arquitetura: toda ferramenta tem permissão, auditoria e limite declarados e **nenhuma** tem parâmetro `company_id`.
3. Rebaixar ou desativar o usuário derruba as permissões do token na chamada seguinte.
4. Token revogado, expirado ou em plano sem IA: 401/403; `past_due` bloqueia.
5. Escrita sem confirmação não grava; com confirmação grava e audita.
6. Limites: página máxima, teto diário e taxa por minuto.
7. Campos financeiros somem sem `financials.view`.
8. Token não funciona em "Acessar como"; token nunca aparece em log ou na URL.
9. Fixture de injeção: texto malicioso nos dados volta como string, sem alterar o comportamento do servidor.
10. A tela do token mostra o token uma única vez; reabrir o guia depois não revela o token (só `SEU_TOKEN`).
11. O bloco de configuração copiado contém o endereço correto e o token só no momento da geração.
12. Os exemplos exibidos respeitam o token: leitura não mostra escrita; sem `financials.view` não mostra margem.
13. O botão "Testar" devolve sucesso com token válido e a causa certa para token errado, plano sem IA e `past_due`.
14. Nenhum exemplo de prompt contém dado real de empresa.

## 7. Estimativa
US$ 12-17 (leitura, com guia de configuração e exemplos) e mais cerca de US$ 4-6 para a fase de escrita. OAuth é à parte. Depende do A04a e do A04b.

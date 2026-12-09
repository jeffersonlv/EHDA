# ADR-0020: OAuth 2.1 no MCP para conectar o ChatGPT (A07)

- **Status:** Aceita
- **Data:** 2026-12-09

## Contexto

O ChatGPT só conecta a um servidor MCP por OAuth 2.1 com PKCE e registro de cliente. O token pessoal (ADR-0019) não basta para ele. O EHDA roda em hospedagem compartilhada Hostinger, que deve continuar sendo a única infraestrutura (ADR-0014).

## Decisão

- **OAuth 2.1 dentro do Laravel**, sem Passport e sem provedor externo. Reaproveita o `McpToken` e as guardas de plano (`McpAccess`).
- **Registro de cliente por DCR agora e CIMD depois.** CIMD exige que o servidor busque URLs escolhidas pelo cliente (risco de SSRF em hospedagem compartilhada).
- **Padrões:** PKCE S256, metadados de recurso (RFC 9728) e de servidor de autorização (RFC 8414), parâmetro `resource` (RFC 8707), RFC 9207 (`iss` na resposta).
- **Redirect** `https://chatgpt.com/connector_platform_oauth_redirect` entra na allowlist do conector.
- **Token OAuth válido só para o MCP**, com as mesmas regras de permissão, plano e atraso do token pessoal.
- **Status:** em desenvolvimento na branch `feature/a07-oauth-dcr`, ainda fora do main.

## Alternativas consideradas

- **laravel/passport:** rejeitado. Traz PKCE, mas não traz DCR nem CIMD, e adiciona camada de tokens e dependências.
- **Provedor externo (Auth0, WorkOS, Stytch):** rejeitado. Quebra a ADR-0014 e cobra por usuário ativo.
- **Servidor de autorização em outro domínio:** rejeitado. Mais peças para operar sem ganho para o cliente.

## Consequências

- Novas rotas `/.well-known/*` e `/oauth/*`; tabelas de códigos e tokens no MySQL; limpeza de vencidos pelo `schedule:run` já existente.
- Spike no Hostinger antes da entrega: confirmar que o WAF não bloqueia `POST /register` e `POST /token`.
- CIMD fica para depois, com estimativa de US$ 3 a 4.
- Configuração pelo Jef no ChatGPT (modo desenvolvedor): cerca de 30 a 60 minutos, com teste em homologação.

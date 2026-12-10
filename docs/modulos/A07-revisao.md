# A07 — Revisão (OAuth do MCP)

**Data:** 10/12/2026 · **Escopo entregue:** metadados de descoberta (`/.well-known`), registro dinâmico de cliente (RFC 7591, `POST /oauth/register`), consentimento do Admin da empresa (`/oauth/authorize`), troca de código com PKCE S256 e refresh com rotação (`/oauth/token`), guia "Conectar pelo ChatGPT" na tela de configurações. Commits: `9dd18c7`, `6207e9f`, `8db9a64`, `ffd76d6`, e as correções desta revisão. Decisão: ADR-0020.

## Como foi revisado

Revisão feita nesta sessão, com leitura do código no `main` e testes. A suíte completa foi rodada: 1840 testes, com 2 falhas que já existiam no `main` (ver Pendências). Não houve revisão separada de QA e de segurança por agentes; esta é a revisão única do ADR-0015, feita pelo mesmo agente.

## Conferido

- **Código de uso único, PKCE e parâmetros** (`OauthService::exchangeCode`): o código é consumido na primeira tentativa, válida ou não. Confere expiração de 60 segundos, cliente, `redirect_uri` exato, `resource` (RFC 8707) e o verificador PKCE com `hash_equals`. Reuso de código revoga o token que ele já emitiu.
- **Consentimento** (`OauthAuthorizeController`): a validação roda de novo no POST, porque os campos escondidos vêm do navegador. Só o Admin da empresa autoriza (`canIssueFor`: plano com IA, usuário ativo, perfil de gestão). Redirect inválido mostra página, sem redirecionar para endereço não confiável. O nome do cliente e o endereço de retorno aparecem na tela, escapados pelo Blade.
- **Registro dinâmico** (`OauthRegisterController`): só HTTPS, ou HTTP apenas para `localhost`/`127.0.0.1`; sem fragmento; limite de 10 cadastros por hora por IP.
- **Acesso do token** (`McpAccess`, `McpToken::isUsable`): revogação, expiração de 60 minutos e audience conferidos a cada chamada. O bloqueio por plano, carência e suspensão é o mesmo do token pessoal.
- **Escrita em duas etapas** (`McpController`): o token de leitura não vê nem chama ferramentas de escrita; a prévia é ligada ao token e ao usuário.

## Achados corrigidos nesta revisão

1. **Refresh sem detecção de reuso (médio).** Quando um refresh já rotacionado era apresentado de novo, a chamada falhava, mas a cadeia continuava viva. Um atacante que tivesse roubado o token mais novo mantinha acesso sem ser barrado. Correção: a rotação guarda o hash anterior em `previous_refresh_token_hash` (migration `2026_12_13_000001`). Se um refresh antigo for apresentado pelo mesmo cliente, o token da cadeia é revogado e fica registrado `mcp.oauth_reuse_detected`. Outro cliente recebe só `invalid_grant`, sem derrubar a cadeia. Testes: `revokes the whole chain...` e `does not revoke the chain...` em `OauthFlowTest`.
2. **Confirmação de escrita não atômica (médio).** `McpController::confirm` lia a prévia com `Cache::get` e só depois a removia com `Cache::forget`. Duas confirmações simultâneas com o mesmo `preview_id` podiam gravar duas vezes (dois fornecedores ou dois empenhos). Correção: `Cache::pull`, que retira a prévia antes de qualquer gravação. Efeito colateral aceito: um `preview_id` de outro token ou usuário, se alguém conhecer o UUID, também sai do cache ao ser recusado.

## Limites conhecidos

- A detecção de reuso cobre só o refresh imediatamente anterior. Um refresh de duas ou mais rotações atrás não é reconhecido. Para cobrir isso seria preciso guardar a cadeia de hashes ou uma família de tokens.
- O cliente é público e registrado por DCR; o consentimento é o controle principal. O endereço de retorno aparece na tela para o Admin conferir.

## Verificação

- `OauthFlowTest`: 17 de 17 verdes, incluindo os dois testes novos de reuso.
- Suíte completa: 1840 testes, 2 falhas. Ambas em `McpTest` (carência de 1 dia e suspensão de 11 dias). O mesmo `McpTest` falha igual no `main` sem estas mudanças, então é problema anterior e não foi causado por esta correção.
- Pint limpo nos arquivos alterados.

## Pendências

- Corrigir as 2 falhas de `McpTest` (carência e suspensão). Causa não diagnosticada nesta revisão; provavelmente relacionada ao relógio ou à data de referência do teste.
- ADR-0020 tem duas linhas de status contraditórias ("Aceita" e "em desenvolvimento na branch, fora do main"). A linha de branch está desatualizada, porque o OAuth está no main.
- Guia do ChatGPT: a conexão depende de um teste ponta a ponta com o ChatGPT real, que não foi feito aqui.

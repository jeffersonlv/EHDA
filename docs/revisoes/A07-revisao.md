# Revisão do A07 (OAuth e MCP) — ADR-0015

- **Data:** 2026-12-12
- **Escopo:** OAuth do MCP (`OauthService`, `OauthTokenController`) e confirmação de escrita do MCP (`McpController`).
- **Processo:** revisão única com uma rodada de correção, conforme ADR-0015. Testes na cópia clonada antes do push direto na main.
- **Commit da correção:** `7a69ec5`

## Achados e situação

### 1. Reuso de refresh token deve revogar a cadeia (RFC 6819 §5.2.2.3)

- **Situação:** já corrigido no main antes desta revisão.
- **Como funciona:** a rotação atualiza a mesma linha de `mcp_tokens`. A linha guarda o hash atual do refresh (`refresh_token_hash`) e o anterior (`previous_refresh_token_hash`). Se um refresh já rotacionado for apresentado de novo, `OauthService::refresh()` revoga essa linha, que é a cadeia inteira, e grava `mcp.oauth_reuse_detected` no log de auditoria.
- **Escopo:** só vale para o mesmo cliente OAuth. Outro cliente recebe `invalid_grant` sem revogação.
- **Teste:** `tests/Feature/Mcp/OauthFlowTest.php`, "revokes the whole chain when a rotated refresh token is presented again" e "does not revoke the chain when a different client presents a rotated refresh token".

### 2. Confirmação de escrita do MCP deve consumir a prévia de forma atômica

- **Situação:** corrigido no commit `7a69ec5`.
- **Problema:** o código usava `Cache::pull`, mas o driver `database` (padrão em produção, sem Redis) executa get e forget em duas etapas. Duas confirmações simultâneas com o mesmo `preview_id` podiam ser aceitas.
- **Correção:** `McpController::consumePreview()` pega um lock de cache por `preview_id` (`mcp-confirm-lock:{id}`, tabela `cache_locks`) antes do `Cache::pull` e libera em seguida. Quem não pega o lock é recusado, e a prévia continua disponível.
- **Teste:** `tests/Feature/Mcp/McpWriteTest.php`, "refuses a confirmation while another request holds the preview lock, and keeps the preview for the next try".
- **Limite:** o ambiente de teste usa cache `array`, então a corrida real no driver `database` não é reproduzível em teste automatizado. A proteção depende do lock no banco.

## Resultado dos testes

- `php artisan test`: 1871 testes passando.
- `pint --test` nos arquivos alterados: passou.

## Pendências

- Nenhuma pendência de código nesta revisão.
- Recomendação futura: teste de concorrência real com driver `database` em ambiente de staging.

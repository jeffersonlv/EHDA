# ADR-0028: Chamados de suporte dentro do sistema

- **Status:** Aceita
- **Data:** 2027-01-02
- **Amplia:** ADR-0016 (acesso de suporte)

## Contexto

Jef pediu que o cliente possa falar com ele de dentro do sistema. Exemplo dele: "não estou conseguindo clicar num botão". O UaiLabs já tem solicitações de suporte e serviu de referência.

## Decisão

1. **Quem abre:** qualquer usuário da empresa, sem permissão de módulo nem módulo adicional. Cada um vê só os próprios chamados, inclusive o Admin da empresa; só o SuperAdmin vê os de todos (Jef, 02/01/2027). Outra empresa → 404; chamado de colega → 403. (No UaiLabs só gerente ou acima abre.)
2. **O que vai no chamado:** assunto, descrição, a tela de onde o usuário veio (só o caminho, editável) e o navegador. Sem anexo nesta versão.
3. **Situações:** `open` (aguarda o suporte), `answered` (aguarda o cliente) e `closed`. Quem escreve por último define a situação. Os dois lados podem encerrar; encerrado não recebe mensagem.
4. **Plataforma:** `/admin/chamados`, no menu, com contador dos que aguardam resposta. Na tela do chamado há o botão "Acessar como" (ADR-0016).
5. **Avisos:** e-mail pela fila a cada mensagem do cliente, para `EHDA_SUPPORT_EMAIL` (vazio: admins ativos da plataforma), e a cada resposta, para quem abriu. O e-mail ao cliente não leva o texto da resposta.
6. **Identidade:** o cliente vê "Suporte", nunca o nome do admin da plataforma. Na auditoria a resposta fica com `meta.via = "platform"`; o texto das mensagens não é gravado nela.

## Consequências

- `SupportTicketQueue` é o único lugar que lê chamados de todas as empresas, só em rotas `platform-admin`.
- Durante o "Acessar como" os chamados ficam bloqueados: o suporte não abre nem responde em nome do cliente.
- Empresa suspensa não entra no sistema, portanto não abre chamado.
- Não há prazo de retenção: os chamados são apagados junto com a empresa.
- Testes: `tests/Feature/Support/SupportTicketsTest.php`.

# ADR-0029: Login em duas etapas, opcional por usuário

- **Status:** Aceita (pedido do Jef em 2027-01-02)
- **Data:** 2027-01-02

## Contexto

O admin da plataforma alcança todas as empresas, e uma senha vazada basta para entrar. O Jef pediu no EHDA o mesmo login em duas etapas do UaiLabs: cada usuário habilita se quiser e pode desabilitar depois. Pediu também que o admin da plataforma possa retirá-lo de quem não conseguir entrar.

## Decisão

- **Opcional**, para qualquer usuário, em `/account/two-factor`. Ativar, trocar os códigos de reserva e desativar pedem a senha atual.
- **Código do aplicativo autenticador** (TOTP, 6 números) mais 8 códigos de reserva de uso único, mostrados uma vez.
- **A senha certa sozinha não abre sessão.** O login fica pendente por 10 minutos na sessão do servidor e é reconferido no envio do código (conta ativa, senha e segundo fator inalterados).
- **Limite de tentativas** por usuário: 5 por minuto e 20 por hora. Um código já usado não vale de novo.
- **Segredo e códigos de reserva cifrados** com a `APP_KEY`, em `two_factor_credentials`, fora da auditoria.
- **Ativar desconecta os outros aparelhos**, inclusive os de "Manter conectado".
- **Quem perdeu o acesso:** o admin da plataforma retira em `/admin/companies/{company}/users`; o Admin da empresa, em `/settings/users`, só dentro da própria empresa e nunca de si mesmo. Para o admin da plataforma: `php artisan ehda:reset-two-factor <e-mail>` no servidor.
- **Pacotes:** `pragmarx/google2fa` e `bacon/bacon-qr-code`, os mesmos do UaiLabs. O QR code é desenhado no servidor.

## Alternativas consideradas

- Código por e-mail: depende da entrega do e-mail e cai junto com uma caixa invadida.
- Obrigatório para todos ou para o admin da plataforma: o Jef decidiu que é opcional.
- `laravel/fortify`: traria rotas e fluxos de login que o EHDA já tem.

## Consequências

- "Acessar como" (ADR-0016) não pede o código do usuário acessado, e durante o acesso de suporte a tela de duas etapas fica bloqueada.
- "Manter conectado" continua valendo por até 30 dias sem pedir o código no mesmo aparelho.
- Trocar a `APP_KEY` invalida os segredos: seria preciso retirar o segundo fator de quem o usa.
- Os tokens do MCP (ADR-0019 e ADR-0020) não passam pelo login e não mudam.

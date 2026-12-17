# ADR-0021: Avisos de sessão por Web Push

- **Status:** Aceita
- **Data:** 2026-12-17

## Contexto

O ADR-0004 marca o edital como pendente quando a sessão passa, e deixa a notificação para depois. Hoje ninguém é avisado antes da sessão, e o usuário precisa lembrar de entrar no sistema para participar. Jef pediu um aviso no navegador antes da sessão de cada edital.

O ADR-0014 proíbe depender de serviços externos. O Web Push depende do serviço de push que o próprio navegador usa (Google para Chrome e Edge, Mozilla para Firefox, Apple para Safari recente). Não há como entregar o aviso com o navegador fechado sem esse serviço, então esta decisão cria uma exceção controlada ao ADR-0014.

## Decisão

- Usar o pacote `laravel-notification-channels/webpush` (com `minishlink/web-push`) e chaves VAPID geradas uma vez por ambiente (`php artisan webpush:vapid`). As chaves ficam no `.env` do servidor e nunca no repositório.
- A única dependência externa aceita é o serviço de push do navegador do próprio usuário. Não entram Redis, WebSocket, captcha, analytics nem outro serviço de terceiros. O envio sai do servidor do EHDA direto para o endpoint que o navegador informou.
- Opt-in explícito: o usuário liga o aviso em **Minha conta › Alertas**, no navegador que quiser. O aviso é por navegador; o estado é o do navegador (permissão e inscrição), não uma preferência guardada no sistema.
- Quando o aviso sai: edital da própria empresa, ainda agendado, com sessão nas próximas `EHDA_PUSH_LEAD_HOURS` horas (padrão 2). Um aviso por par usuário × edital, garantido pela tabela `tender_push_reminders` com chave única.
- Quem recebe: usuários ativos da empresa dona do edital que tenham inscrição. Nunca usuário de outra empresa (ADR-0003), nem admin da plataforma.
- Envio pela fila (`database`, cron a cada minuto, `ehda:send-tender-reminders`), igual ao resumo diário. O pedido web nunca faz o envio.
- Inscrição (`push_subscriptions`) pertence ao usuário. Remoção só do próprio usuário, pela sessão. Endpoint só `https://`.
- Service worker em `public/sw.js`, na raiz do site. Só mostra o aviso e abre o edital ao clicar.

## Limites conhecidos

- Safari no iPhone só entrega aviso no iOS recente, com o EHDA instalado na tela inicial. A tela avisa isso.
- O aviso depende de o cron rodar a cada minuto e de a fila processar o envio. Se o envio falhar, o par é liberado para a próxima execução tentar de novo.
- Não há aviso por e-mail nesta versão; o resumo diário (A03b) continua sendo o canal de e-mail.

## Alternativas consideradas

- **Só avisos dentro do sistema:** segue o ADR-0014 sem exceção, mas não avisa com o navegador fechado, que era o objetivo.
- **Aviso por e-mail antes da sessão:** já existe o resumo diário; um aviso por hora seria ruído e não resolve o caso do navegador.
- **Serviço de push pago de terceiros:** mais uma dependência externa sem ganho para este caso.

## Consequências

- Nova dependência de pacote Composer, aprovada pelo Jef antes da implementação (CLAUDE.md).
- Exige configurar VAPID no servidor de produção antes do primeiro aviso. Sem as chaves, o comando não envia nada e não quebra.
- A exceção ao ADR-0014 vale só para o serviço de push do navegador.

# ADR-0026: Termos de Uso e Política de Privacidade com aceite por usuário

- **Status:** Aceita
- **Data:** 2027-01-02

## Contexto

Antes da primeira empresa real, o EHDA precisa de termos de uso e de uma política de privacidade. O Jef pediu a implementação em 02/01/2027, com texto genérico por enquanto; a revisão final do texto fica para antes da produção.

## Decisão

- Duas páginas públicas: `/termos-de-uso` e `/politica-de-privacidade`. Os textos ficam em `lang/pt_BR/legal_terms.php` e `legal_privacy.php`.
- Uma versão só para os dois textos, em `config/legal.php`. Mudar um texto exige mudar a versão e a data; com isso todos aceitam de novo.
- Todo usuário de empresa aceita em `/aceite` antes de usar o sistema (middleware `EnsureLegalAccepted`). O Admin da empresa aceita também em nome dela.
- O aceite fica em `legal_acceptances` (usuário, empresa, versão, data e IP), somente inclusão, e na auditoria (`legal.accepted`).
- O administrador da plataforma não aceita. No acesso de suporte (ADR-0016) o aceite é negado e não é exigido.
- O MCP não exige o aceite: um token já emitido continua valendo, mas criar um novo passa pela área logada.
- `EHDA_LEGAL_ENFORCED=false` desliga a exigência sem novo deploy de código.

## Alternativas consideradas

- Aceite só pelo Admin da empresa: não registra a ciência de cada pessoa que usa o sistema.
- Textos no banco, editáveis em tela: mais código e perda do histórico que o Git já dá.

## Consequências

- No primeiro acesso depois da publicação, todos os usuários de empresa veem a tela de aceite uma vez.
- **Pendente antes da produção:** razão social, CNPJ, endereço, canal de contato e encarregado de dados; foro; prazos de guarda. O log de acesso guarda hoje 30 dias e o IP da auditoria 90 dias; conferir com o prazo de 6 meses do art. 15 do Marco Civil da Internet. Revisão por advogado recomendada.

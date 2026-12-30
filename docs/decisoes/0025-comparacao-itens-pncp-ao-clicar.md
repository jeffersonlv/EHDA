# ADR-0025: Comparação dos itens com o PNCP ao clicar

- **Status:** Aceita
- **Data:** 2026-12-30
- **Altera:** ADR-0023, decisão D10 ("a interface nunca chama a API do PNCP durante uma requisição do usuário")

## Contexto

Os itens de uma licitação são guardados no banco local e podem mudar no PNCP depois. Jef pediu um botão na tela "Escolha os itens que entram no edital" que compare com o PNCP e, se estiver desatualizado, ofereça atualizar.

## Decisão

Ao clicar em "Comparar com o PNCP", a requisição lê os itens do PNCP na hora, em uma única consulta (várias páginas, se houver), com prazo de 25 segundos. Ela não grava nada: só mostra o que entrou, saiu ou mudou. A atualização é um segundo clique, que usa o mesmo coletor do "Buscar itens agora". Se a API não responder no prazo, a tela mostra erro e o usuário tenta de novo.

Essa é uma exceção controlada à D10, válida só para esse clique, no mesmo modelo do ADR-0024.

## Consequências

- O resultado aparece no clique, mas depende do PNCP responder em até 25 segundos.
- Cada clique gasta uma consulta ao PNCP. O intervalo mínimo entre chamadas (config `pncp.http`) continua valendo.
- Alternativa recusada: só enfileirar para o coletor. Piora a espera e não atende o pedido de ver a diferença na hora.

# ADR-0024: Busca de itens sob demanda ao clicar

- **Status:** Aceita
- **Data:** 2026-12-30
- **Altera:** ADR-0023, decisão D10 ("a interface nunca chama a API do PNCP durante uma requisição do usuário")

## Contexto

Na coleta do PNCP (ADR-0023), o botão "Buscar itens agora" só punha a licitação na fila do cron. Mesmo com a fila priorizando os pedidos, o item chegava só no minuto seguinte ao clique, mais o tempo da busca. Jef pediu que um pedido de um único item saísse da fila e chegasse o mais rápido possível.

## Decisão

Ao clicar em "Buscar itens agora", a requisição tenta buscar os itens daquela licitação na hora, em uma única execução do coletor, com prazo de 25 segundos. Essa é uma exceção controlada à D10 do ADR-0023, e vale só para esse clique.

- Se a trava do coletor de itens estiver ocupada (o cron está rodando), o pedido só entra na fila, como antes.
- Se a API não responder no prazo, ou der erro, a licitação continua na fila e o cron tenta depois, com a mesma espera por licitação.
- A busca respeita o limite de espaço do banco pncp e grava do mesmo jeito que o cron (idempotente).
- Só a busca de itens de um clique usa essa exceção. A lista de licitações e os arquivos continuam só pelo cron.

## Alternativas consideradas

- Manter a fila (ADR-0023 D10 inteiro): o item chega em até 1 minuto. Recusada pelo Jef.
- Processo ou fila de trabalho em segundo plano: exige Redis ou um worker permanente, o que a hospedagem compartilhada não tem (ADR-0014).

## Consequências

- O clique pode demorar até 25 segundos no pior caso, quando a API do PNCP está lenta.
- A interface passa a depender da API do PNCP nesse único caminho. Se a API cair, o clique continua funcionando pela fila.
- Testes cobrem: item coletado no clique, falha que volta para a fila, e trava ocupada que volta para a fila.

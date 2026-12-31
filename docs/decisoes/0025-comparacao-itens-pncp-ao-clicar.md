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

## Atualização (2026-12-31)

- O botão "Comparar com o PNCP" saiu da tela "Escolha os itens que entram no edital" e fica na tela "Licitação do PNCP", onde está também o botão "Importar para edital".
- A comparação cobre o edital inteiro: objeto, órgão, UASG e unidade, modalidade, modo de disputa, número, valor estimado, datas das propostas, situação e sistema de origem, além dos itens. Cada campo que mudou aparece com o valor guardado e o valor do PNCP.
- A leitura usa a consulta da compra (`/api/consulta/v1/orgaos/{cnpj}/compras/{ano}/{sequencial}`) e não aplica o filtro de escopo nem de prazo, para que uma licitação já encerrada continue comparável.
- "Atualizar" grava os dados do edital e depois os itens, com a mesma trava e a mesma guarda do "Buscar itens agora". Não mexe em `pncp_updated_at`, para o cron continuar detectando a mudança.

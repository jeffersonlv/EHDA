# ADR-0004: Atualização automática do status do edital na data da sessão

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

Depois da sessão pública, o resultado do edital precisa ser registrado para liberar o pós-venda e manter os indicadores corretos. Depender da memória do usuário gera editais sem resultado.

## Decisão

Um job agendado verifica os editais cuja data/horário da sessão já passou e marca `status_pendente = true`. O sistema destaca esses editais (dashboard, lista e detalhe) e pede ao usuário o resultado: venceu, perdeu, desclassificado, inabilitado ou impugnado.

## Alternativas consideradas

- Atualização manual sem alerta: descartada, é justamente o problema.
- Consultar o resultado automaticamente nos portais de compras: possível evolução futura, fora do escopo inicial.

## Consequências

- Precisa de fuso horário configurável por empresa.
- Notificação (e-mail ou no sistema) pode ser adicionada depois.

# ADR-0023: Licitações abertas do PNCP como módulo pago

- **Status:** Aceita
- **Data:** 2026-12-28
- **Amplia:** ADR-0014 (exceção controlada para uma API externa), ADR-0003 (tabelas globais), ADR-0017 (módulo adicional pago)

## Contexto

O EHDA quer oferecer às empresas a busca de licitações abertas publicadas no Portal Nacional de Contratações Públicas (PNCP) e a importação de uma delas como edital do sistema. A base vem de uma única fonte, a API pública do PNCP, e precisa ser mantida em segundo plano, sem depender de serviços pagos nem de processo permanente na hospedagem compartilhada.

Jef aprovou as decisões D1 a D11 do prompt da tarefa A08 (28/12/2026). Este ADR as registra e explicita os pontos que tocam outros ADRs.

## Decisão

1. **Módulo desativado por padrão (D1).** Nasce desativado para todas as empresas, atuais e novas, em qualquer plano, inclusive Diamond, IA e teste grátis.
2. **Ativação só pelo admin da plataforma (D2),** por empresa, em `/admin`.
3. **Preço (D3):** R$ 39/mês em Silver e Gold; incluído em Diamond e IA. "Incluído" não significa ativado: o item 1 continua valendo.
4. **Cobrança manual (D4).** A tela informa o preço. O módulo não gera cobrança nem altera assinatura, MRR ou financeiro.
5. **Menu bloqueado com módulo desativado (D5),** no padrão de `Navigation::locked()`, sem link e com texto curto sobre como contratar.
6. **Fonte única: PNCP (D6).** A interface diz "licitações publicadas no PNCP", nunca "todas as licitações do Brasil".
7. **Filtro de coleta (D7):** só entram licitações com recebimento de propostas aberto, nas modalidades 4, 5, 6, 7 e 8 (dispensa só com "Dispensa com disputa"; código a confirmar na tabela de domínio do PNCP).
8. **Alertas (D8)** ficam para a fase 2 e não fazem parte desta entrega.
9. **Hospedagem compartilhada (D9):** sem processo permanente, Redis ou serviço pago. A coleta roda por cron próprio a cada minuto, com limite de 50 segundos por execução.
10. **A interface nunca chama a API do PNCP durante uma requisição do usuário (D10).** Ela lê somente o banco local.
11. **Dois bancos (D11):** os dados do PNCP ficam em um banco MySQL separado, com usuário próprio, na mesma conta da Hostinger. O banco principal guarda só o que pertence à empresa (ativação, auditoria, número de controle do PNCP no edital importado).

### Os quatro pontos explicitados

- **ADR-0014 (exceção controlada):** a API do PNCP é a única dependência externa permitida, e só para a atualização da base. Se ela cair ou responder com erro, apenas a coleta para (com espera crescente de 2, 5, 15 e 30 minutos). O restante do EHDA continua funcionando, inclusive a busca, que lê a base já coletada.
- **ADR-0003 (tabelas globais):** as tabelas `public_notices`, `public_notice_items`, `public_notice_files`, `pncp_sync_runs` e o ponto de retomada são públicas e globais, sem `company_id`. Elas ficam listadas na exceção de `tests/Arch/ArchitectureTest.php`, com o motivo comentado. Tudo o que pertence à empresa (ativação, editais importados, auditoria) segue com `BelongsToCompany`, isolamento e teste empresa A × empresa B.
- **Dois bancos (D11):** a base do PNCP pode ser refeita a partir da API a qualquer momento. O banco principal não pode: nada nele é reconstruível a partir do PNCP. Por isso as migrations do PNCP são separadas (`database/migrations/pncp`), rodam só com `--database=pncp` e não são tocadas por `migrate` ou `migrate:fresh` do banco principal. Não há chave estrangeira, `JOIN` nem transação entre os dois bancos; a ligação é só pelo número de controle.
- **ADR-0017 (módulo adicional pago):** passa a existir um módulo pago à parte. Fica como exceção à regra "todos os módulos existem em todos os planos", restrita a este módulo. Os demais módulos seguem iguais em todos os planos.

## Alternativas consideradas

- **Consultar a API do PNCP a cada busca:** descartada. Teria latência, dependência a cada clique e risco de bloqueio por excesso de chamadas (HTTP 429).
- **Guardar a base do PNCP no banco principal:** descartada. Misturaria dados reconstruíveis com dados da empresa e aumentaria o risco de perda no `migrate:fresh`.
- **Processo permanente ou fila Redis para a coleta:** descartada pela D9 e pelo ADR-0014.
- **Coletor dentro do `schedule:run`:** descartado. Atrasaria o status dos editais e os e-mails, que dependem do mesmo cron.

## Consequências

- Duas conexões de banco no mesmo projeto. Testes usam uma segunda conexão SQLite.
- `public/deploy.php` e os scripts em `deploy/` passam a rodar também as migrations do PNCP.
- O banco `pncp` pode ficar indisponível sem afetar o restante do sistema; só o módulo mostra "indisponível no momento".
- O limite de espaço do plano compartilhado (a confirmar; alguns planos limitam em 3 GB) fica em 2,9 GB por padrão, configurável. Ao atingi-lo, a coleta de itens e arquivos para e um alerta é registrado.
- `tenders.uasg` deixa de ser obrigatória (ver `docs/modulos/A08-licitacoes-abertas.md`).
- Uso da API do PNCP depende de a hospedagem permitir o domínio `pncp.gov.br` (ver o plano, seção de riscos).

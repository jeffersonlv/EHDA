# M6a (Painel, recebimento da compra e backlog) — revisão única (QA + segurança + code review)

- **Revisor:** agente `revisor` (ADR-0015, revisão de 02/12) · **Data:** 2026-12-02
- **Escopo:** `git diff 8be24aa..HEAD` (7 commits, master), sem `public/build`. Itens [a] do plano M06 e "Respostas do diretor de TI (02/12/2026)". Suíte informada (1437 Pest, 126 Vitest) não foi rerodada por inteiro.
- **Execução:** uma sonda Pest descartável (já removida, árvore limpa) para confirmar o REV7-01; sondas `php -r` para o REV7-02 e o REV7-03.

## Veredito: **Aprovado com correções**

Nenhum achado alto. O risco principal (×1000) está contido: `BrazilianNumber` só é chamado em Form Requests, controllers, views de total e seeder; nenhum serviço ou classe pura relê valor canônico; toda reexibição de valor guardado passa por `Money::input`/`inputTrim` e o `old()` volta como foi digitado. Painel isolado por empresa, sem valor de compra, e as funções de janela são portáveis. Um médio (alertas de "vence hoje" classificados como vencido/atrasado) e seis baixos.

## Achados

### REV7-01 — Média — `app/Services/Dashboard/DashboardData.php:215` (`$expired = $until->lt($today)`) e `:294-295` (`$late = $due->lt($today)`)
`$today` é a meia-noite **no fuso da empresa** (`Company::today()`, hoje 03:00 UTC em São Paulo), mas `valid_until` e `delivery_due_at` são datas lidas como meia-noite **UTC**. `lt()` compara instantes: um documento que vence hoje (00:00 UTC < 03:00 UTC) cai em "vencido" e uma entrega prevista para hoje cai em "atrasada". Confirmado com sonda (hoje 02/12, documento com validade 02/12 e compra com entrega 02/12): o cartão diz "0 atrasadas · 1 prevista nos próximos 7 dias" (o SQL compara strings de data e está certo), mas a lista "Atenção" mostra "Venceu em 02/12/2026" e "Entrega atrasada: PE …, item …", com rank 0 e tom de perigo. O teste `applies the day limits…` só confere os números dos cartões, não a classificação dos alertas. Para fusos com deslocamento positivo, o `(int) diffInDays` dos alertas de orçamento também erraria em um dia (no Brasil, todos negativos, está certo por truncamento).
**Correção:** comparar datas, não instantes: `$until->toDateString() < $today->toDateString()` (idem para `$due` e `$expired`), ou criar as datas com `CarbonImmutable::parse($x, $company->timezone())`. Teste: documento com validade hoje e compra com entrega hoje aparecem como "vence hoje"/"prevista", tom neutro/aviso, e o cartão e o alerta concordam.

### REV7-02 — Baixa — `tests/Feature/Architecture/RouteArchitectureTest.php:173-175` (teste de auditoria)
O filtro testa `getName().' '.uri()` com `/(^|[.\/])audit/i`. Rota **sem nome** cuja URI começa com `audit` (ex.: `Route::get('audit-logs', …)`) vira `" audit-logs"`: o espaço antes de `audit` não casa com `(^|[./])` e a rota passa despercebida (confirmado: `" audit-logs"` → 0). Também não cobre `activity`, `log`, `history`, `historico`. A lógica (`[] || class_exists(AuditViewFilter)`) está correta e o teste não foi enfraquecido; só tem esse furo.
**Correção:** testar nome e URI separadamente (`preg_match` em cada um, com `(^|[.\/-])(audit|auditoria|activity|history|historico)`), e, opcionalmente, um teste de arquitetura que limite quem usa `App\Models\AuditLog` em consultas (hoje só `TenderResultController::history`, que usa lista fechada de ações `tenders.*`).

### REV7-03 — Baixa — `app/Support/BrazilianNumber.php:21` (`parse`)
`preg_replace('/\s+/u', '', $value)` devolve `null` para texto com bytes UTF-8 inválidos (confirmado) e o `(string)` o transforma em `''`. Em campo opcional (frete, tributo, preço de referência) a entrada forjada `freight=%FF` vira vazio e passa sem erro (a regra pula valor vazio); em obrigatório vira "obrigatório". Só por requisição forjada, sem efeito financeiro (vira vazio, nunca número), mas contradiz "inválido devolve o texto como veio" e o espelho JS.
**Correção:** `$text = preg_replace('/\s+/u', '', $value) ?? preg_replace('/\s+/', '', $value);` (ou `mb_check_encoding` e devolver o original). Teste: `"\xFF1"` não vira `''`.

### REV7-04 — Baixa — `app/Support/Pricing/PriceSimulationCsv.php:60-66` x `:47`
Depois do R1b, `cost`, `freight`, `tax`, `margin` e `reference` saem com separador de milhar (`1.234,56`, via `Money::input`), enquanto `final_price`, `final_total` e as margens saem sem (`1234,56`, via `str_replace`). No Excel pt-BR ambos abrem como número, mas a mesma planilha mistura formatos (e em Sheets/LibreOffice en-US `1.234,56` vira texto). Antes tudo era sem milhar. Mesma observação, sem milhar nos dois lados, em `QuoteCsv`.
**Correção:** CSV sempre sem milhar (`str_replace('.', ',', $canonical)` para todas as colunas, `inputTrim` sem milhar só nas telas). Teste: coluna `cost` com 1234,56 e `final_price` no mesmo formato.

### REV7-05 — Baixa — `app/Services/PostSale/PurchaseService.php:199` (`markReceived`) e `:209` (`unmarkReceived`)
Não são idempotentes: com a tela velha aberta (ou duplo envio), um segundo "Marcar como recebida" **sobrescreve a data** para o dia do segundo clique (perde a data real de recebimento, que é "hoje" por decisão D5) e grava outro `purchases.received`; "Desfazer" numa compra já não recebida grava `purchases.unreceived` sem efeito. Sem valor financeiro, mas o dado do cartão de entregas e a trilha ficam imprecisos.
**Correção:** se `received_at !== null` em `markReceived` (e `=== null` em `unmark`), retornar sem gravar nem auditar (e a tela mostra o estado atual). Teste: duas chamadas seguidas mantêm a primeira data e uma única linha de auditoria.

### REV7-06 — Baixa (fora do diff, mesma regra do REV2-01) — `app/Http/Controllers/ProductController.php:37` e `resources/views/products/index.blade.php:110,130`
A lista de produtos conta e exibe "Fornecedores" (`suppliers_count`) para quem não tem "Ver" em Fornecedores; só a coluna com os nomes depende de `$canSeeSuppliers`. É o mesmo problema do REV2-01 (contagem de outro módulo sem "Ver"), em outro ponto não listado no plano.
**Correção:** `withCount('suppliers')` e a coluna só com `$canSeeSuppliers`. Teste análogo ao `BacklogM6aTest`.

### REV7-07 — Baixa — `app/Services/Dashboard/DashboardData.php:102-113` (alertas de editais)
Pendentes e sessões saem na mesma consulta com `limit 5` e pendentes primeiro. Com 5 ou mais pendentes, nenhuma sessão (nem a de hoje) chega à lista "Atenção", embora o cartão "Sessões nos próximos 7 dias" mostre N. É o desvio já declarado no plano (limite por fonte), mas esconde um alerta de rank 1 atrás de pendentes antigos.
**Correção:** aceitar e documentar, ou separar `limit` (3 pendentes + 3 sessões, `union`/duas consultas mantendo contagem constante).

## Observações (sem severidade)

- **Funções de janela:** `count/sum/min(...) over ()` com `WHERE` e `LIMIT` são calculadas antes do `LIMIT`, sobre as linhas filtradas (correto para todos os cartões). Portáveis para MySQL 8.0+, MariaDB 10.2+ e SQLite 3.25+. **Não funcionam em MySQL 5.7.** Registrar o requisito mínimo no plano de implantação. Sem colação, sem funções de data (todas as datas são limites ligados como parâmetro, Carbon em UTC nos instantes), `cast(round(amount * 100) as signed)` vale em MySQL, MariaDB e SQLite; `sum` volta como string em MySQL e o `(int)` cobre. Alias `total`/`rank` não são palavras reservadas problemáticas (`rank` só como chave PHP).
- `BacklogM6aTest` procura `from "tenders"` (aspas do SQLite); em MySQL (crases) o teste passaria vazio. Só importa se a suíte rodar em MySQL.
- Entrada ambígua por desenho (R1): quem digita `1.500` querendo 1,5 obtém 1500 (fixture do diretor). A tela mostra o total antes de gravar, então é visível; opcional: dica no campo de quantidade.

## O que está OK

- **R1 / ×1000:** `BrazilianNumber` só em `app/Http/Requests`, `PriceSimulationController` (borda), views de total (`_note-line`, `note-form`, `result-form`) e `database/seeders`; o teste de arquitetura bloqueia `App\Services`, `App\Support\{Pricing,PostSale}` e `App\Models` e não foi enfraquecido. `Money::scaled/quantityToMilli/percentToBasisPoints` aceitam só canônico (`'1.234'` com 2 casas = nulo; `'1.500'` = 1,5). Toda reexibição verificada: formulários de edital, orçamento, simulação, resultado, empenho e compra (`Money::input`/`inputTrim` do banco; `old()` verbatim); `data-quantity` do resultado agora em pt-BR (o JS o lê por `parseNumber`); link do CSV do comparativo (`inputTrim` → o parser relê igual); `exportParams`, `quantityDefault`, `PriceSimulationService::prefill`/`PurchaseService::draft` (pt-BR para a tela, nunca relidos por serviço). `inputTrim`/`input` fazem ida e volta exata (teste `round-trips every formatted value`). `formValues()` na prévia usa o valor já normalizado pelo Form Request. Paridade PHP × JS pela mesma fixture (50 casos, inclui NBSP e tab); `normalize` devolve o texto sem espaços se inválido.
- **Painel:** tudo pelo escopo global `company` (qualificado) e, nos `join`, `company_id` igual nos dois lados; sem soft delete nas tabelas. Cartão e alertas só com "Ver" na fonte (editais; pós-venda exige editais + pós-venda; órgão, produto e fornecedor só com "Ver" no respectivo módulo). Valor em R$ só em "Empenhos do mês" (soma de `commitment_notes.amount`, venda). Compras: só contagem e datas; nenhum custo, frete, tributo ou margem lido. Janelas: sessões = `period=next7` (início do dia local a fim do dia hoje+7 em UTC); orçamentos "há mais de 7 dias" = solicitado até hoje-7; documentos pelo mesmo escopo do menu; mês corrente com limites abertos. `NavigationBadges::remember` só para fontes visíveis e é descartado no `terminating`; 5 consultas no painel, constante (teste com 1 e 60 registros).
- **Recebimento:** rotas dentro de `scopeBindings()` (item de empenho do edital da URL; A×B e A×A' dão 404 antes do 403, testados); `viewPostSale` + `PurchasePolicy::markReceived` (mesma empresa, Editar em pós-venda, Ver em Editais; sem Margens, e a tabela mostra o botão sem exigir Margens). Gravação por atribuição direta e `saveQuietly` (campos fora do `$fillable`); data = hoje no fuso da empresa, não editável; `received_by` do usuário; auditoria `purchases.received/unreceived` só com a data (o `Auditable` não registra custo, frete nem tributo). Migration com rollback.
- **REV2-01:** `withCount('tenders')`/`withMax` só com "Ver em Editais" em órgãos e documentos; colunas e células escondidas; teste conta as consultas. **REV4-05:** `from` só em POST e só string; origem resolvida no escopo da empresa (404 fora dela), `authorize('view')`, cópia de produto, orçamento e item no servidor; sem origem, os campos forjados do corpo são ignorados; o botão não carrega mais campos ocultos de origem.
- **Testes alterados:** remoção de `Money::parse` e dos testes dele coberta por `BrazilianNumberTest` (fixture) e por `Money::scaled` canônico (inclui `'1.234'` = nulo, `'11,20'` = nulo); `br()` no `PostSaleFixtureTest` faz o papel da borda e mantém os mesmos valores esperados (`'1,005'`→`'1.005'` continua rejeitado); `postSale.test.js` e `CompanyAreaAccessTest` refletem o comportamento novo; `DatabaseSeederTest` ajusta contagens do seed (+1 empenho, +1 compra) e restringe a lista de compras ao PE 112 (`take(2)`); `RouteArchitectureTest` 29 → 31 rotas. Nenhuma asserção foi enfraquecida.

## Correções e aceite

Pendente: REV7-01 (média) e, de preferência na mesma rodada, REV7-02 a REV7-07. REV7-06 e REV7-07 dependem de decisão do diretor (escopo e limite de alertas).

## Correções e aceite (02/12/2026)

REV7-01 a REV7-07 corrigidas pelo dev numa rodada única, cada uma com teste. Decisão do diretor em REV7-07: no máximo 3 alertas por tipo dentro dos 10. Requisito de banco registrado: **MySQL 8.0+ ou MariaDB 10.2+** (funções de janela); verificar a versão na próxima atualização da homologação. Suíte: 1444 Pest, 126 Vitest. **M6a aceito.**

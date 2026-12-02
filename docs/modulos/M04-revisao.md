# M4 (Calculadora) — revisão única (QA + segurança + code review)

- **Revisor:** agente `revisor` (ADR-0015, revisão de 02/12) · **Data:** 2026-12-02
- **Escopo:** `git diff d0e6731..HEAD` — commits 43f9198, 0d2fbd7, 8c77750, 84f4db4 (master).
- **Execução:** suíte informada pela implementação (1135 Pest, 46 Vitest) não foi rerodada; foram rodados apenas dois testes descartáveis (já removidos) para confirmar REV4-01 e REV4-02.

## Veredito: **Aprovado com correções**

Nenhum achado alto. Um médio (REV4-01, CSV corrompe valores negativos justamente nas linhas "Não compensa") e seis baixos. Isolamento, permissões e matemática estão sólidos; as correções são pequenas.

## Achados

### REV4-01 — Média — `app/Support/CsvExporter.php:67` (efeito em `app/Support/Pricing/PriceSimulationCsv.php:66-68`)
A neutralização de fórmula prefixa `'` em qualquer texto que comece com `-`. Margem líquida negativa (preço de referência abaixo do custo, o caso "Não compensa") sai como `'-5,50`, `'-110,00`, `'-11,00` nas colunas "Margem líquida unitária/(%)/total". Confirmado exportando uma simulação (custo 10, ref 5): o Excel mostra texto com apóstrofo, não número, e soma/ordenação quebram. Os testes só cobrem `=HYPERLINK`, nenhum valor negativo.
**Correção:** em `PriceSimulationCsv`, valores numéricos que a própria classe formata (regex `^-?\d+(,\d+)?$`) não passam pela neutralização (por exemplo, `cell()` recebe um marcador/objeto "número" ou o exportador isenta números já formatados, nunca texto de usuário). Manter a neutralização para título, fornecedor, produto, etc. Teste: simulação com margem negativa deve exportar `-5,50` sem apóstrofo e título `=...` continuar com apóstrofo.

### REV4-02 — Baixa — `app/Http/Controllers/PriceSimulationController.php:161`
`array_map('strval', array_intersect_key($request->old(), $values))`: se o POST traz um campo como array (`cost[]=x`), a validação falha, o redirect volta ao formulário e o GET responde **500** ("Array to string conversion"). Confirmado (status 500). Só atinge quem forja a requisição, mas é erro de servidor evitável em rota autenticada.
**Correção:** ignorar valores não-string (`array_filter(..., 'is_string')`) ao montar `$effective`, e checar `old()` com array no Blade (`$field`). Teste: store com `cost[]` seguido de GET deve dar 200.

### REV4-03 — Baixa — `app/Support/Money.php:69` x `resources/js/pricing.js:48`
O espelho JS não é idêntico no pré-tratamento: `normalize` remove qualquer espaço em branco (`\s+`, inclusive NBSP e tab), `Money::parse` só remove espaço comum (`' '`). Valor colado com NBSP (comum vindo de planilha/PDF) mostra resultado ao vivo, mas o servidor recusa ao salvar/calcular. Sem risco de dinheiro errado (o servidor decide), só experiência confusa.
**Correção:** igualar os dois (por exemplo, `preg_replace('/\s+/u', '', ...)` no PHP, ou o inverso) e acrescentar um vetor ao `price-calculator-cases.json`/teste de parse nos dois lados.

### REV4-04 — Baixa — `app/Support/Pricing/SimulationVisibility.php:19,31`
`$products` é calculado (uma consulta de permissão por requisição) mas nunca lido: nenhum controller, view ou CSV usa `$see->products`. O plano 3.6 diz que o nome do produto continua visível, então o comportamento está correto; sobra código morto.
**Correção:** remover o campo e a linha do construtor, ou usá-lo de fato (se o diretor mudar de ideia sobre o nome do produto).

### REV4-05 — Baixa — `resources/views/calculator/index.blade.php:79-80,146` (+ `PriceSimulationService::save`)
"Salvar como nova" a partir de uma simulação salva só leva a origem pelos `<input hidden quote/tender_item>`, que só são renderizados com "Ver" em Orçamentos/Editais. Quem não tem esse "Ver" gera uma cópia **sem origem e com `product_id` nulo** (perde o produto e o vínculo) sem aviso. Não vaza dado; é perda silenciosa de histórico.
**Correção:** documentar como comportamento aceito, ou esconder "Salvar como nova" quando a simulação tem origem que o usuário não pode ver, ou copiar origem/produto no servidor a partir da simulação original (rota `store` com `from=<uuid>` resolvida no escopo).

### REV4-06 — Baixa — `app/Http/Controllers/PriceSimulationController.php:156-210` e `app/Support/Money.php:35,128`
Qualidade: (a) o docblock diz "finos", mas `tool()` monta a lista de orçamentos recentes (consulta com regra de 90 dias), `tryResult()` e `formValues()` ficam no controller; o mapa de valores de `show()` repete o de `formValues()`/`prefill()` (mesmos `Money::input`/`inputTrim`); mover para o serviço ou para `PriceDraft`. (b) Há agora dois arredondamentos de "valor × quantidade": `Money::multiply` (M3, `intdiv(+500)`, não simétrico para negativos, quantidade em texto) e `Money::multiplyMilli` (M4, simétrico); o risco é divergência futura em M5. (c) `uuid()` do controller usa `/^[0-9a-f-]{36}$/i`, mais frouxo que um UUID; inofensivo (a consulta é por `where uuid`), mas `Str::isUuid` diz o que quer.
**Correção:** extrair, unificar `multiply` em cima de `multiplyMilli` (com teste do M3 como rede) e usar `Str::isUuid`.

### REV4-07 — Baixa — `app/Support/Money.php:69` (repete REV3-03, ainda sem decisão)
Sem vírgula, o ponto é decimal: "1.000" em Quantidade vale 1 unidade, não mil. Na calculadora isso divide o valor total e a margem total por 1000 sem erro, e o JS espelha (sem alerta). Não é regressão (mesma convenção do M2/M3), mas na ferramenta de decisão o impacto é maior.
**Correção:** decisão do diretor, a mesma de REV3-03 (milhar com exatamente 3 dígitos sem vírgula, ou dica/aviso no campo "Quantidade").

## O que está OK

- **Isolamento:** 8 rotas, todas com `auth`, `company` e `can:` (teste de arquitetura), `{simulation}` por UUID com o escopo global da empresa (404 antes de 403, inclusive admin da plataforma); `quote` e `tender_item` validados por `Rule::exists(...)->where('company_id')` e resolvidos de novo pelo escopo; origem de outra empresa recusada em store/preview e ignorada (sem mensagem) no prefill; `company_id`, `product_id`, `created_by` e resultados removidos de query, corpo e JSON (`ForgetsInput`); na correção (PUT) a origem é descartada. `product_id` vem da origem no servidor. Sem rota aninhada, logo sem `scopeBindings` pendente. Filtros `tender`/`q` usam subconsultas escopadas.
- **Permissões:** 5 ações da Calculadora na policy base; "Margens" por `SimulationVisibility` (Ver implícito pelo resolver cobre export sem view); margem líquida e números das etapas 2-3 ausentes do HTML (blocos `@if`, nem existem no DOM), do JS (`showMargins`), da lista e do CSV (`financials.export`). Não existe JSON de prévia (a prévia é HTML do servidor). "Negar Ver" em Orçamentos/Editais: relações só carregadas com "Ver", colunas do CSV, filtro e busca por número ignorados, entradas descartadas.
- **Dinheiro:** só inteiros (BigInt no JS), `ceilDiv` apenas no valor final, demais saídas `roundDiv` meio-para-cima simétrico, servidor recalcula tudo e nunca lê resultados do cliente (testado); limites de `decimal(14,2)`/`(14,3)` e `MAX_FINAL_CENTS` com `PriceOutOfRange`; as multiplicações mais largas cabem em 64 bits (`final*tax` ≤ 1e18, `multiplyMilli` devolve `null` em estouro, igual PHP/JS); quantidade em milésimos; casas a mais são erro, nunca arredondamento; soma tributo+margem ≥ 100% recusada.
- **CSV, throttle, auditoria, exclusão:** neutralização de `= + - @ TAB CR` mantida para textos (exceto REV4-01), `throttle:exports`, auditoria de criar/corrigir/excluir (`Auditable`) e de `price_simulations.exported` (com `with_margins`), bloqueios P7 em orçamento, produto, item (remoção e troca de produto) e edital com FK `restrict` de rede; `$fillable` só com entradas (teste de arquitetura), `forceFill` no serviço; `safe()->only` nas entradas.
- **Mudanças em testes M1-M3:** `NavigationTest` (Calculadora passou a aparecer), `QuotesPermissionTest` (rota falsa removida, a real existe), `QuoteAnswerTest` e `QuoteComparisonPageTest` (`assertDontSee('Simular')` virou `assertSee`, para quem vê a Calculadora) e `M01IsolationQaTest` (simulação entra na varredura) refletem o comportamento pretendido; nenhuma asserção foi enfraquecida. `PriceCalculatorFixtureTest` (teste do diretor): só `base_path()` → `dirname(__DIR__, 2)` no dataset, mesmo arquivo de vetores; benigno, mas é arquivo de aceite do diretor e convém ele ratificar.
- **Lacunas de teste (cobrem REV4-01/02):** nenhum teste de CSV com valor negativo nem de campo-array no formulário.

## Correções aplicadas pelo diretor (02/12/2026)

- **REV4-01:** novo `App\Support\CsvNumber`; números formatados pelo sistema (margem líquida unitária, % e total) passam sem apóstrofo. Texto do usuário continua neutralizado (inclusive `-2`, regra do M0). Testes: unitário em `CsvExporterTest` e exportação com margem negativa em `PriceSimulationFlowTest`.
- **REV4-02:** `old()` só com valores texto, no controller e no Blade. Teste: POST com `cost[]` seguido de GET dá 200.
- **REV4-03:** `Money::parse` remove qualquer espaço Unicode (`/\s+/u`), igual ao `normalize()` do JS. Teste com NBSP e tab.
- **REV4-04:** `SimulationVisibility::$products` removido.
- **Ratificado:** a troca `base_path()` → `dirname(__DIR__, 2)` no `PriceCalculatorFixtureTest`.
- **Backlog:** REV4-05 ("Salvar como nova" sem Ver perde origem/produto) → M6, junto das telas de permissão; REV4-06 (controller menos fino) → refatoração oportuna; REV4-07 = REV3-03 (entrada numérica brasileira) → M6/M8.

Suíte: 1139 Pest, 46 Vitest, Pint OK.

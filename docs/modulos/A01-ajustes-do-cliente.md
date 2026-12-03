# A01 — Ajustes pedidos pelo cliente (lote 1)

**Data:** 03/12/2026 · **Status:** planejado, aguardando respostas de Jef · **Estimativa:** US$6–9 (1 dev Sonnet + revisão única + 1 rodada)

| # | Pedido | Diagnóstico | Plano |
|---|---|---|---|
| 1 | Tirar "unidade compradora" e UASG do cadastro de Órgãos públicos | Hoje `public_bodies` tem `buying_unit` e `uasg` obrigatórios, com UASG única por empresa. | Migration remove `buying_unit` e `uasg` (troca o índice único por um índice simples em `name`); formulário, lista, busca e opções de seleção passam a mostrar só o nome. |
| 2 | UASG só no edital, depois do número | O edital mostra a UASG do órgão. | `tenders.uasg` (6 dígitos) logo após o número no formulário; cabeçalho "PE 112/2026 · UASG 123456"; busca de editais por UASG. **Migração de dados:** cada edital existente recebe a UASG do seu órgão antes de a coluna sair do órgão (nada se perde). |
| 3 | "Em edital e em produtos, poder pesquisar o projeto" | Já existe busca na lista de editais (número, objeto, órgão) e na de produtos (nome). | **Aguardando esclarecimento** (ver perguntas). |
| 4 | Cadastrar órgão, segmento e produto sem sair do edital | Hoje o formulário do edital tem só links que abrem outra página (perde o que foi digitado). | Botão "+ Novo" ao lado do órgão e do produto de cada item, abrindo uma janela (modal) com o formulário curto; ao salvar, a opção já vem selecionada. O modal de produto permite criar o segmento na hora. Só aparece para quem tem "Criar" no módulo; mesmas validações e auditoria do cadastro normal. |
| 5 | No "Informar resultado" do pós-venda, o cálculo não aparece | No código atual o total por item e o resumo aparecem (conferido no navegador: R$ 27.600,00 + R$ 21.000,00 = R$ 48.600,00). A homologação ainda roda a versão do M5a, que tinha um erro na quantidade usada nesse cálculo, corrigido no M6a (R1b). | Conferir na homologação depois do próximo deploy; se ainda falhar, corrigir neste lote. **Aguardando confirmação** de qual tela/cálculo (ver perguntas). |
| 6 | Na calculadora, frete sobre o total, não por unidade | Hoje o frete é por unidade e a fórmula é (custo + frete) ÷ (1 − tributo − margem). | Campo vira **"Frete total"**; preço final unitário = ⌈(custo × qtd + frete total) ÷ (qtd × (1 − tributo − margem))⌉ ao centavo, em inteiros (sem arredondar o frete por unidade no meio). Margem líquida e veredito calculados sobre os totais na referência. Origem do orçamento copia o frete total (sem dividir). **Simulações já salvas:** frete convertido para total (frete × quantidade), para manter o resultado delas. Novos casos de teste gerados pelo diretor; texto do bloco "Como o cálculo é feito" atualizado. |

## Respostas de Jef (03/12/2026)

- **Item 3:** "pesquisar o projeto" = **pesquisar o produto**: no item do edital, campo de busca de produto (digitar parte do nome e escolher) no lugar da lista longa; na lista de Produtos, a busca já existe por nome — incluir também o segmento.
- **UASG no edital:** **obrigatória**, 6 dígitos.
- **Item 5:** na homologação o total **não apareceu para um item** (os outros apareceram). O dev deve reproduzir na versão atual com todos os estados de linha (travado por empenho, vencido sem preço, preço com espaços/"R$", quantidade fracionada ou com milhar, usuário sem Editar, celular) e corrigir o caso que falhar; o diretor confere na homologação após o deploy.

## Fixture do item 6

`tests/Fixtures/price-calculator-cases.json` regenerada pelo diretor com o frete **total** (regra em `rule`): os 23 casos do M4 com o frete convertido para total + 10 casos novos (frete que não divide exato, quantidade fracionada, frete zero, q = 1 igual à fórmula antiga, frete negativo/3 casas inválidos). O exemplo do protótipo continua dando R$ 15,69.

## Implementação

**Status:** implementado em 03/12/2026 (4 commits: UASG, busca/cadastro rápido, resultado, frete total). Nada enviado ao remoto.

1. **Órgãos e UASG (itens 1 e 2).** Uma migration só (`2026_12_07_000001`): cria `tenders.uasg`, copia a UASG do órgão para cada edital, torna a coluna obrigatória e só então remove `buying_unit`/`uasg` de `public_bodies`, trocando a unique `(company_id, uasg)` por índice simples `(company_id, name)`. O `down()` recria as colunas (UASG vinda do edital mais antigo do órgão; sem edital, `000000`; índice simples, não unique). UASG: exatamente 6 dígitos, obrigatória, logo após o número; cabeçalho "PE 112/2026 · UASG 123456"; a busca de editais filtra pela UASG do edital. A UASG do edital fica visível mesmo sem a permissão Ver em Órgãos. Seeders e factories atualizados.
2. **Busca de produto no item (item 3).** Combobox acessível (setas, Enter, Escape) em Alpine CSP (`productPicker` em `components.js`, só métodos), busca por nome, tipo e segmento sem diferenciar acentos. O `<select>` nativo continua no HTML: sem JS o formulário funciona como antes. A lista de produtos também busca pelo nome do segmento.
3. **Cadastro rápido (item 4).** Botões "+ Novo" (órgão e produto) só para quem tem Criar, em `<dialog>` nativo fora do `<form>` do edital. O modal de produto cria segmento na hora. Os endpoints são os próprios `store` existentes: respondem JSON 201 quando `expectsJson()`, reaproveitando Form Requests, policies, auditoria, isolamento por empresa e CSRF. Sem JS, os links antigos seguem funcionando.
4. **Resultado do pós-venda (item 5).** Reproduzido com Playwright em todos os estados de linha: o total não aparecia quando o preço era digitado com "R$" (o JS dava "—" e o servidor recusava o valor). Correção: `BrazilianNumber::parseMoney` (remove "R$" inicial) no Form Request do resultado e no de empenho, e `stripCurrency` em `pricing.js`. Testes de regressão: `ResultFormTotalsTest` (Pest) e bloco novo em `tests/js/postSale.test.js` (Vitest).
5. **Frete total (item 6).** `PriceCalculator` e `pricing.js` (BigInt) implementam a `rule` da fixture; `PriceCalculatorFixtureTest` e `pricing.fixture.test.js` passam sem alteração. Chaves de saída de `PriceResult`/JS mantidas. Origem pelo orçamento copia o frete total (sem dividir). Migration `2026_12_07_000002` converte `price_simulations.freight` para total (× quantidade, meio-para-cima ao centavo) e o `down()` reverte (÷ quantidade). Textos, bloco "Como o cálculo é feito" e explicação passo a passo atualizados.

**Decisões e desvios a registrar**

- Limites de entrada da calculadora (`MAX_INPUT_CENTS`, `MAX_QUANTITY_MILLI`), de acordo com a fixture: acima deles o resultado é `out_of_range`. Totais acima de 2^53−1 centavos são aproximados (float no PHP, `BigInt(Number(x))` no JS) e aparecem como "—" na tela.
- `calculate` (JS) recebe decimais canônicos; `calculateTyped` interpreta o texto digitado em pt-BR (heurística de `BrazilianNumber`, "7.125" digitado = 7125). A tela usa `calculateTyped`.
- `calculation_version` continua 1: o resultado das simulações antigas não muda, só a interpretação do campo (convertido pela migration).
- Simulações antigas passam a exibir o frete total; a conversão por unidade → total pode perder até meio centavo no `down()`.

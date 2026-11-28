# M01 — Cadastros · Relatório de QA

- **Agente:** `qa` (ADR-0015) · **Data:** 2026-11-28 · **Objeto:** implementação do M1 descrita em `M01-cadastros.md` (plano, respostas do diretor e seção "Implementação", desvios Y1–Y11).
- **Ambiente:** PHP 8.3.6, SQLite (memória nos testes; arquivo separado `/tmp/qa-m1/qa.sqlite` para seed e navegador), Node + Vite, Chrome headless (`/usr/bin/google-chrome`) com Playwright para Python, servidor embutido do PHP com `APP_DEBUG=false`. Sem MySQL, sem Excel/LibreOffice, sem Hostinger.
- **Resultado geral:** M1 **aprovado com ressalvas**. Nenhum achado de severidade alta. 1 média (mesmo achado que o SEC1-01 do agente `seguranca`), 4 baixas. Nenhum critério de aceite falhou; A2 e A12 têm partes não verificáveis aqui.

## 1. Comandos executados

| Comando | Resultado |
|---|---|
| `php artisan test` (suíte do dev, antes do QA) | 554 testes, verde, nenhum `skip` |
| `php artisan test` (com os testes do QA e do `seguranca`) | 672 passam + 7 pulados: 4 do QA (`skip('BUG QA1-NN')`) e 3 do `seguranca` (`skip('SEC1-NN')`, fora deste relatório) |
| `npx vitest run` | 9 testes, verde |
| `vendor/bin/pint --test` | limpo (inclui `tests/Feature/QA/M01*`) |
| `php artisan migrate:fresh --seed` (SQLite, base separada) | ok: 2 empresas, 8 órgãos, 8 segmentos, 13 produtos, 8 fornecedores, 9 contatos, 21 vínculos, 10 documentos; nenhum fornecedor com 2 principais nem com contatos e 0 principal |
| `php artisan db:seed` de novo | mesmos números (não duplica) |
| `php artisan migrate:rollback --step=7` + `migrate` | ok (as 7 migrations do M1, na ordem inversa) |
| `npm run build` | ok — mas o CSS gerado difere do commitado (QA1-05); arquivos de `public/build` restaurados depois |
| `npm audit --audit-level=high` · `composer audit --locked` | 0 vulnerabilidades · sem advisories |
| `curl` sem sessão em `/documents/{uuid}/download` · `/storage/{path}` | 302 para `/login` · 404 |

## 2. Critérios de aceite

| # | Situação | Evidência / observação |
|---|---|---|
| A1 | **Passou** | Pest, Vitest e Pint verdes. A suíte do dev não tem `skip`; os `skip` restantes são dos testes de QA/segurança que apontam achados. |
| A2 | **Passou** (SQLite) / **não verificável** (MySQL) | Rollback de 7 e migrate ok. Em MySQL ficam sem verificação `ESCAPE '!'`, `lockForUpdate`, FK `restrictOnDelete` e coluna `DATE` (teste novo simula `valid_until` gravado como `Y-m-d` puro e passa). |
| A3 | **Passou** | Varredura **automática** de todas as rotas com parâmetro que seja model `BelongsToCompany` (não só o inventário fixo do dev): registro da B → 404 em GET/PUT/DELETE, HTML e JSON, para Admin, Gestor, Operador, perfil vazio e usuário com "Negar Ver"; varredura de todas as rotas GET (inclusive as com parâmetro, abertas com registros da A, e listas/exports filtrados com UUIDs da B) sem nome, CNPJ, UASG ou UUID da B; contadores (segmentos, menu) só da A. |
| A4 | **Passou** | No navegador como `a2` (Operador) em 390 px: "Novo" aparece, "Excluir"/"Exportar" não; export forçado → 403. Testes por ação e "Negar Ver" em todas as rotas de cada módulo → 403. |
| A5 | **Passou** | `12345`, `1234567`, letras, espaço interno e dígitos Unicode recusados; espaços nas pontas aparados; a mesma UASG da empresa B aceita; duplicada na mesma empresa (também com espaços) recusada; UASG como array → erro de validação, sem 500. |
| A6 | **Passou** | Teste com 25 rodadas aleatórias (manter/remover/adicionar contatos, chaves não contíguas, principal indicado ou não): sempre 0 principais sem contatos e exatamente 1 com contatos; `is_primary` injetado e índice fora da faixa recusados. |
| A7 | **Passou** | Alfanumérico com máscara, minúsculo e com espaços aceito; zeros/letra repetida, letras nos DV, 13/15 caracteres, outros separadores e dígitos Unicode recusados; mesmo CNPJ alfanumérico em duas empresas ok, duplicado na mesma empresa (com/sem máscara, minúsculo) recusado. |
| A8 | **Passou** | Segmento com produtos: HTML volta com erro, JSON → 409 com o motivo (com a contagem), `segments.delete_blocked` auditado, nada apagado; depois de mover os produtos, exclui. |
| A9 | **Passou** | 10 MB exatos aceito e 10 MB + 1 byte recusado pela rota; HTML/PHP/texto com nome `.pdf` e MIME `application/pdf` recusados; PDF real com MIME do navegador `text/plain`/`octet-stream`/`image/png` aceito (decide o conteúdo); `.PDF` maiúsculo aceito; nomes hostis (`....//`, `%2e%2e%2f`, `C:\`, RTL override, `...pdf`, aspas e `;`) nunca entram no caminho. Sem sessão → login; `/storage/...` → 404. |
| A10 | **Passou** | `attachment`, `application/pdf`, `no-store`, `nosniff`; nomes com `%`, aspas, CJK e emoji baixam sem 500; arquivo sumido do disco → 404; linha da A apontando para o arquivo da B ou com `..` → 404. |
| A11 | **Passou** | Seed: 1 "Vencido", 1 "Vence em 14 dias", contador 2. Teste novo em 6 fusos (São Paulo 23:59 e 00:00, Tóquio 00:30, Kiritimati UTC+14, Noronha, Rio Branco): `status()`, filtros da lista, CSV por situação, faixa e contador do menu concordam; "Vence hoje" vira "Vencido" exatamente à meia-noite local; documentos de edital (`tender_id`) fora do contador. |
| A12 | **Passou** (parser) / **não verificável** (Excel) | CSV lido por parser com `;`, BOM e aspas: mesmas linhas da tela para 15 combinações de filtros nas quatro listas; nenhuma célula de nenhuma coluna de texto começa (nem depois de espaços) com `=`, `+`, `-`, `@`, tab ou CR; `;`, aspas e quebra de linha ficam na mesma célula; auditoria com os mesmos filtros e o número de linhas. Abrir no Excel/LibreOffice não foi possível nesta sessão. |
| A13 | **Passou** | `CadastrosAuditTest` do dev verde; exportação auditada conferida de novo. |
| A14 | **Passou** | Testes de arquitetura do dev verdes. |
| A15 | **Passou com ressalvas** (QA1-03, QA1-04) | 15 telas (listas, formulários, detalhe, segmento) em 390/768/1440: sem rolagem horizontal com os dados do seed, nenhum alvo < 44 px abaixo de 1024, nada a < 16 px da borda, tabelas viram cards (órgãos/produtos só no celular; fornecedores/documentos também no tablet — Y8), barra Salvar fixa no rodapé abaixo de 1024, nenhuma requisição externa, console sem erro/CSP. Nomes com `<script>`/`<img onerror>` aparecem como texto. |
| A16 | **Passou** | Telas em pt-BR; `TranslationKeysTest` verde. |
| A17 | **Passou** | Nenhum pacote novo; audits limpos. |

## 3. Achados

| ID | Severidade | Resumo |
|---|---|---|
| QA1-01 | **Média** | Nomes de fornecedores e de produtos aparecem para quem não tem "Ver" no outro módulo (= SEC1-01) |
| QA1-02 | Baixa | Limite de exportação e de download dividem o mesmo contador |
| QA1-03 | Baixa | Lista de produtos no desktop com linhas altas; "+N fornecedores" só no `title` |
| QA1-04 | Baixa | Texto longo sem espaço causa rolagem horizontal em tabelas e no caminho do fornecedor |
| QA1-05 | Baixa | `npm run build` depende do cache de views; CSS commitado ≠ build limpo |

### QA1-01 — Dados de um módulo visíveis sem "Ver" nele (média)

Mesmo achado que o `SEC1-01` do agente `seguranca` (registrado nos dois relatórios de propósito).

1. Perfil com só `products.view` (ou Gestor com ajuste "Negar Ver" em Fornecedores) abre `/products` → a coluna "Fornecedores" mostra os nomes dos fornecedores.
2. Com `products.export`, o CSV de produtos traz a coluna "Fornecedores" com os nomes.
3. Perfil com `suppliers.export` sem "Ver" em Produtos → o CSV de fornecedores traz "Produtos vinculados" com os nomes dos produtos.

O próprio desvio Y8 diz "não expor a lista de produtos a quem não pode vê-los", e as telas de formulário já escondem (fornecedor sem `products.view` não vê a tabela de produtos; produto sem `suppliers.view` não vê os fornecedores). A lista de produtos e os dois CSV não seguem a mesma regra. Sugestão: mostrar a coluna/colunas cruzadas só com "Ver" no outro módulo (a contagem "Fornec." pode ficar). Os chips de segmentos na lista de fornecedores foram aceitos no Y8 e não entram aqui. Testes: `M01PermissionQaTest.php`, três testes com `skip('BUG QA1-01')`.

### QA1-02 — Exportação e download no mesmo contador de throttle (baixa)

1. Logado, baixar 10 PDFs em menos de 1 minuto (limite do download: 60/min).
2. Clicar em "Exportar" em qualquer lista → **429** até o minuto passar.

Causa: `throttle:10,1` e `throttle:60,1` sem prefixo usam a mesma chave (só o ID do usuário), então downloads e exports somam no mesmo contador. Sugestão: limitadores nomeados (`RateLimiter::for('exports')`, `'downloads'`) ou prefixo (`throttle:10,1,exports`). O limite de 10 exports/min somando as quatro listas foi mantido e está testado. Teste: `M01CsvQaTest.php` → "keeps the export limit (10/min) separate from the download limit (60/min)" (`skip('BUG QA1-02')`).

### QA1-03 — Lista de produtos no desktop e "+N" sem texto visível (baixa)

Comparado com `design/canvas/Produtos.dc.html`:

1. Em 1440 px os botões "Editar"/"Excluir" ficam empilhados; cada linha passa de ~53 px (protótipo) para ~113 px e nomes curtos quebram ("Desinfetante lavanda 5 / L"). A coluna Nome fica estreita.
2. Quando um produto tem mais de 2 fornecedores aparece "+1"; os demais nomes ficam só no atributo `title`, que não aparece no toque (celular/tablet) nem no card. Isso vai contra o ADR-0009 ("sem perda de informação").

Sugestão: ações lado a lado (`flex-row`/`whitespace-nowrap`) no desktop e, no card, listar todos os nomes (ou expandir no toque).

### QA1-04 — Texto longo sem espaço quebra o layout (baixa)

Com dados extremos (nome de fornecedor de 115 caracteres sem espaço, unidade compradora de 81, nome de produto de 92):

1. 1440 px: `/suppliers` e `/products` com rolagem horizontal (a tabela passa da tela).
2. 768 px: `/public-bodies`, `/products` e o detalhe do fornecedor com rolagem horizontal.
3. 390 px: o caminho ("Fornecedores / {nome}") do detalhe do fornecedor estoura a largura.

Nomes reais com espaços (testados com 150+ caracteres) quebram linha corretamente; o risco real são URLs, e-mails ou códigos colados. Sugestão: `break-words`/`[overflow-wrap:anywhere]` nas células de tabela, cards e no caminho.

### QA1-05 — Build do front depende do cache local de views (baixa)

`tailwind.config.js` (M0) inclui `./storage/framework/views/*.php` no `content`. O CSS commitado no M1 (`public/build/assets/app-wtpby-ni.css`) tem 176 regras a mais que um `npm run build` limpo nesta sessão (ex.: `bg-blue-600`, `bg-amber-600`, `-mt-5`, vindas de views compiladas de páginas de erro de pacotes). Não falta classe usada pelas telas, mas o resultado muda conforme a máquina e o CI gera outro arquivo. Sugestão: tirar `storage/framework/views` do `content` (as views do app já estão em `resources/**`).

### Observações (não são bugs)

- **CSV:** célula que começa com quebra de linha (`\n=1`) não recebe `'`; LF não está na lista do plano e Excel/LibreOffice não avaliam fórmula assim. Registrado em teste.
- **Testes com upload falso:** o `UploadedFile::fake()->mimeType(...)` faz a regra `mimetypes` usar o MIME informado; em produção o Laravel detecta pelo conteúdo. O teste novo usa um `UploadedFile` real para provar que o MIME do navegador não decide.
- **Unicidade por caixa:** nomes de segmento/produto "Limpeza" e "limpeza" convivem no SQLite e são recusados no MySQL (collation `_ci`). Comportamento do MySQL é o desejado; vale lembrar no `hostinger-dev`.
- **Editar documento com troca de arquivo:** `update()` dos dados e `replace()` do arquivo rodam em transações separadas; se a gravação do arquivo falhar, os dados novos ficam salvos com o arquivo antigo. Sem perda de arquivo; só registro.
- O plano previa rotas aninhadas de contatos/vínculos; não existem (D1, Y4): contatos e vínculos só mudam pelos formulários de fornecedor/produto, cobertos pelos testes de isolamento e permissão.

## 4. Testes adicionados (`tests/Feature/QA/`, só testes, sem código de produção)

| Arquivo | Cobre |
|---|---|
| `M01IsolationQaTest.php` | Varredura automática de rotas com model de empresa (404 para B em HTML e JSON com 5 perfis diferentes, registros e arquivo da B intactos); varredura de todas as rotas GET (com e sem parâmetro, listas e exports filtrados com UUIDs da B) sem dado da B; contadores só da A; contato/produto da B no formulário da A; nenhum par `product_supplier` entre empresas; download com caminho de outra empresa ou `..`; login exigido em toda rota; ID numérico e UUID em outra caixa não resolvem |
| `M01PermissionQaTest.php` | "Negar Ver" fecha todas as rotas de cada módulo (inclusive export, create e download); menu e contador somem; filtros e vínculos de produto ignorados sem "Ver" em Produtos; vínculo de fornecedor ignorado na criação de produto; PUT de quem só vê → 403 sem mexer em contatos; criar fornecedor já inativo não funciona; "Negar Excluir" sobre o Gestor; QA1-01 (3 pulados) |
| `M01RulesQaTest.php` | Exclusão bloqueada (409/flash/auditoria) e liberada depois de mover produtos; exclusão sem bloqueio em todos os cadastros; contato principal em 25 rodadas aleatórias; `is_primary` injetado, índice fora da faixa; seção de contatos ausente × vazia; CNPJ (10 casos) e unicidade alfanumérica; UASG (9 casos), apara espaços, array; busca com `%`, `_`, `!`, `\`, aspas e acento nas quatro listas e exports; parâmetros estranhos sem 500; paginação de 20 com filtros no link e export ignorando a página |
| `M01DocumentsQaTest.php` | 10 MB exatos × 10 MB + 1 byte pela rota; MIME do navegador não decide; HTML com MIME PDF; `.PDF` maiúsculo; 6 nomes hostis; substituição inválida mantém arquivo e dados; download com nomes difíceis; arquivo sumido → 404; validade em 6 fusos (status × filtros × CSV × faixa × menu); virada exata à meia-noite local; fallback de fuso/dias inválidos; `valid_until` como `DATE` puro; documento de edital fora do contador |
| `M01CsvQaTest.php` | CSV = tela em 15 combinações de filtros; nenhuma célula vira fórmula em nenhuma coluna das quatro exportações; separador/aspas/quebra de linha; LF registrado; auditoria com filtros e linhas; limite de 10 exports/min por usuário; QA1-02 (pulado) |

Total: 56 testes (105 execuções com os datasets): 101 passam, 4 pulados com `skip('BUG QA1-NN')` — tire o `skip` junto com a correção.

## 5. Não verificado nesta sessão

- A2 em MySQL/MariaDB (`ESCAPE '!'`, `lockForUpdate`, FKs, `DATE`, collation) — `hostinger-dev`.
- A12 abrindo o CSV no Excel/LibreOffice pt-BR.
- Limites de upload do PHP no Hostinger (`upload_max_filesize`/`post_max_size` ≥ 12M, D9).

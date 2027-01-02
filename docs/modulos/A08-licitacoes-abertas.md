# A08 — Licitações abertas do PNCP (plano, fases 0 e 1)

- **Status (atualizado em 02/01/2027, pente fino):** o plano original (28/12/2026) foi executado. Existem código e testes no main: coletor (`ehda:pncp-sync`, `ehda:pncp-items`, `ehda:pncp-refresh-organs`), busca e detalhe, comparação de itens sob demanda, importação para edital (`PublicNoticeImport`), ativação por empresa (`company_module_activations`) e painel `/admin/pncp`. O coletor roda em produção. Ainda falta: revisão final (relatório). Os testes de isolamento entre empresas existem em `tests/Feature/PublicNotices/` e `tests/Feature/Pncp/`, mas a cobertura por rota ainda não foi conferida. As seções abaixo são o plano histórico.
- **Data:** 2026-12-28
- **ADR:** [0023](../decisoes/0023-licitacoes-abertas-pncp.md) (Aceita)
- **Base do repositório:** `origin/main` em `43707c3`, igual ao HEAD da cópia na nuvem, sem alterações pendentes.

## 1. Estado de partida

- **Pasta local (DELLJEFF, somente leitura):** branch `claude/project-thread-g8u64a`, HEAD `0ae4cd2`, sem alterações não commitadas, **2 commits atrás** de `origin/main`. Não é a `main`. Não foi alterada. Antes de rodar testes lá, é preciso `git checkout main && git pull`.
- **Graphify:** `commitSha` `43707c3` = HEAD. Confirmado com `grep` onde o grafo não basta.
- **Ferramentas de rede:** o domínio `pncp.gov.br` está bloqueado no ambiente de nuvem (HTTP 403 pelo proxy). Por isso **nenhuma chamada real à API foi feita**. Ver seção 7.

## 2. Impacto (Graphify `graphify_impact` com risco)

| Símbolo | Quem depende (resumo) | Cuidado |
|---|---|---|
| `Module` (enum) | `PermissionManager`, `PermissionResolver`, `CompanyScopedPolicy`, `RolePolicy`, `UserPolicy`, `TenderRequest` (`canSee`), `Role::permissionMatrix`, `McpController`, `Navigation::visible`, `AppServiceProvider::registerPermissions`, `OverrideMatrix`, `OverrideUpdater`, `RoleRequest`, `UserPermissionsRequest`. Testes ligados: `M01PermissionQaTest`, `TenderQuickCreateTest`. | Novo caso `PublicNotices` aparece na matriz de todos os perfis. Há hotspot sem teste em `RoleRequest`/`UserPermissionsRequest`. |
| `DefaultRoles` | `presets()` (Gestor = todas as ações, Operador = Ver/Criar/Editar), `ensureFor`, `CompanyProvisioner`, `DatabaseSeeder`, `CompanyFactory`, `UserFactory`, `Pest.php` (`roleOf`). | `presets()` dá Criar e Editar ao Operador em todo módulo. Precisa de exceção para `PublicNotices`. `DatabaseSeeder` e `CompanyProvisioner` sem teste direto. |
| `TenderService` | `TenderController` (store/update/destroy), `DeletionGuard`, `DocumentStorage`, `TenderStatusUpdater`, `syncItems`, `lockedFieldsChanged`. | **Hotspot sem teste direto** (score 10). A importação do PNCP vai pelo mesmo serviço: ajustar com cuidado e cobrir antes de mexer. |
| `Navigation` | `items`, `visible`, `locked`, `pattern`; `NavigationBadges`; `PermissionResolver`. | `locked()` hoje só trata o plano IA. D5 pede um padrão genérico para módulo bloqueado. **Hotspot sem teste de `locked`** (score 8). |
| `PlanService` | `DashboardController` (admin), `StorageUsage`, `PlanManager`, `SuspendOverdueCompanies`, `DocumentStorage`, `BlockExportsDuringGrace`, `McpAccess`, `OauthService`, `PermissionManager::setActive`, `UserService::create`, `Navigation::locked`, `PingTool`, `DigestScheduler`. | Não muda. O módulo PNCP não usa `PlanService` para decidir acesso; usa o próprio serviço de ativação (D3: "incluído" não é ativação). |
| `TenderRequest` | `canSee` em `TenderRequest` (linha 118). Sem teste direto. | Campo `uasg` vai ficar opcional (seção 5.3). |

Conclusão: a mudança de `Module` e `DefaultRoles` é a que mais espalha. Antes de alterar, rodar `graphify_tests_for` e escrever teste de matriz de permissões para a empresa existente.

## 3. Arquivos afetados (estimativa)

**Novos (fase 0, banco `pncp`):**
- `config/pncp.php`; `config/database.php` (conexão `pncp`)
- `app/Models/Pncp/*` (ou `app/Models/Pncp*.php`): `PublicNotice`, `PublicNoticeItem`, `PublicNoticeFile`, `PncpSyncRun`, `PncpSyncCursor`, com `$connection = 'pncp'`
- `app/Services/Pncp/`: `PncpClient` (HTTP, 20 s, `https://pncp.gov.br` apenas, sem seguir redirecionamento para outro domínio), `PncpSyncRunner` (orquestra prioridades), `PncpSyncLock` (trava com expiração), `PncpBackoff`, `PncpRecordMapper` (valida tipos, converte datas de Brasília para UTC), `PncpCleanup`, `PncpSpaceGuard`
- `app/Console/Commands/PncpSync.php` (`ehda:pncp-sync`)
- `database/migrations/pncp/*.php` (5 migrations)
- `tests/Feature/Pncp/*`, `tests/Fixtures/pncp/*.json` (respostas gravadas)

**Novos (fase 1):**
- `app/Enums/Module.php`: caso `PublicNotices = 'public_notices'`, `actions()` → só `View`
- `app/Services/Pncp/PublicNoticeSearch` (busca, interface atrás de uma classe: FULLTEXT no MySQL, equivalente em SQLite nos testes)
- `app/Services/PublicNotices/PublicNoticeActivation` (ativação, auditoria, serviço único de "a empresa tem o módulo?")
- `app/Services/PublicNotices/PublicNoticeImporter` (usa `TenderService` para gravar; uma única transação)
- Migration no banco principal: `company_public_notice_activations` (company_id, status, activated_at, activated_by, changed_at, changed_by) e `tenders.pncp_control_number` (único por empresa, nulo)
- Migration no banco principal: `tenders.uasg` passa a `nullable` (reversível, ver 5.3)
- Controllers finos: `PublicNoticeController` (index/show/import), `Admin\PublicNoticeSyncController` (painel), `Admin\CompanyPublicNoticeController` (aba Plano)
- Policy `PublicNoticePolicy` (View) e rotas
- Views Blade: `public-notices/index`, `public-notices/show`, `public-notices/import`, `admin/pncp/index`, parte da aba Plano em `admin/companies/...`
- Traduções `lang/pt_BR/public_notices.php` e chaves em `permissions.php`/`plans.php`

**Alterados:**
- `app/Services/Permissions/DefaultRoles.php`: `presets()` ganha exceção para `PublicNotices` (Gestor e Operador só com Ver)
- `app/Support/Navigation.php`: `locked()` generalizado para o módulo PNCP desativado; menu com item bloqueado
- `app/Http/Requests/Tenders/TenderRequest.php`: `uasg` opcional; `app/Services/Tenders/TenderService.php`: aceitar `pncp_control_number` sem fazer dela campo de formulário; `app/Models/Tender.php`
- `app/Mcp/Tools/CreateTenderTool.php`, `UpdateTenderTool.php`, `GetTenderTool.php`, `ListTendersTool.php`: UASG opcional
- `app/Http/Controllers/TenderController.php` e exportação de editais: UASG opcional
- `tests/Arch/ArchitectureTest.php`: exceção para modelos do PNCP (motivo comentado)
- `config/database.php`, `.env.example`
- `public/deploy.php`, `deploy/update.sh`, `deploy/install.sh`, `deploy/git-bootstrap.sh`: rodar `migrate --database=pncp --path=database/migrations/pncp --force`
- `lang/pt_BR/*` e `resources/views/...` (ajuda da página, ao fechar)

## 4. Rotas (resumo)

| Rota | Quem | Observação |
|---|---|---|
| `GET /licitacoes-abertas` | Ver em `public_notices` | 404 se desativado; 403 se ativo sem Ver |
| `GET /licitacoes-abertas/{uuid}` | Ver | UUID; lê só o banco local |
| `GET /licitacoes-abertas/{uuid}/importar` e `POST` | Ver + Criar em Editais | Bloqueado no acesso de suporte (ADR-0016) |
| `GET/PUT /admin/companies/{company}/plano/licitacoes-abertas` | Admin da plataforma | Ativar/desativar com confirmação |
| `GET /admin/pncp` | Admin da plataforma | Painel de acompanhamento |

Limite de requisição (throttle) na busca e na importação. Acesso de suporte: busca e detalhe permitidos; importação bloqueada.

## 5. Modelo de dados

### 5.1 Banco `pncp` (migrations em `database/migrations/pncp`, versão no próprio banco)

- `public_notices`: uuid; `pncp_control_number` (único); órgão CNPJ e razão social; código e nome da unidade; UF; município; modalidade; modo de disputa; número; ano; sequencial; objeto; valor estimado (nulo se sigiloso ou não informado); indicador de sigilo; abertura e encerramento das propostas (UTC); situação; sistema de origem; link de origem; data de atualização no PNCP; estado da coleta de itens e de arquivos; timestamps. Índice FULLTEXT em `objeto` (MySQL).
- `public_notice_items`: número, descrição (FULLTEXT), quantidade, unidade, valor unitário estimado; único (`public_notice_id`, `number`).
- `public_notice_files`: título, tipo, URL (só `http`/`https`). Nunca o conteúdo.
- `pncp_sync_runs`: início, fim, tipo, chamadas, gravados, alterados, erros, 429 recebidos, situação.
- `pncp_sync_cursors`: tipo de consulta, modalidade, período, página, última atualização bem-sucedida.
- `pncp_sync_locks` (ou chave em `pncp_sync_runs`): trava com `expires_at`.

Sem dados de pessoa física da API.

### 5.2 Banco principal

- `company_public_notice_activations`: `company_id`, `status`, `activated_at`, `activated_by`, `changed_at`, `changed_by` (`BelongsToCompany`). Cada mudança grava `audit_logs`.
- `tenders.pncp_control_number` (char/varchar nulo, único por `company_id`).
- `tenders.uasg` deixa de ser `NOT NULL` (ver 5.3).

### 5.3 UASG opcional — ponto que exige atenção

Hoje `tenders.uasg` é `char(6) NOT NULL`, com índice `(company_id, uasg)` e unicidade de nome por empresa, pela migration `2026_12_07_000001`. O prompt pede:
- tornar a coluna nullable (migration reversível, sem inventar UASG para editais já sem ela; o `down()` precisa de regra para editais sem UASG, pois a reversão para NOT NULL não pode preencher com dados inventados, então **o `down()` deve falhar com mensagem clara se houver editais sem UASG**, ou preencher apenas com `'000000'` mediante confirmação. Proposta: falhar, para não inventar dado);
- validar `6 dígitos` apenas quando informada (`nullable|digits:6`);
- preencher a UASG a partir do PNCP só quando a origem for Compras.gov.br e o código tiver 6 dígitos.

**Pergunta para você:** o `down()` deve falhar se houver editais sem UASG (proposta) ou preencher com um valor padrão?

## 6. Fases e critérios

### Fase 0 — coletor (branch `feature/a08-fase-0`)

Implementação conforme o prompt, seção 5. Pontos adicionais do plano:
- `PncpClient` com `Http::timeout(20)`, `withOptions(['allow_redirects' => false])`, verificação TLS padrão, só `https://pncp.gov.br`; resposta 204 = vazio; 429 (HTML) e 5xx = erro com backoff; JSON inválido = erro sem gravar.
- Intervalo mínimo de 5 s entre chamadas (`config/pncp.php`), não inicia chamada que estoure os 50 s.
- Gravação em lote idempotente por `pncp_control_number` (`upsert`), itens e arquivos recoletados quando muda `dataAtualizacao`.
- Limpeza diária: remove licitações encerradas há mais de 30 dias (somente do banco `pncp`).
- Limite de espaço: consulta `information_schema` do banco `pncp` a cada ciclo; 2,9 GB por padrão.
- `PNCP_SYNC_ENABLED=false` por padrão.
- Cron próprio do hPanel: `* * * * * cd /home/<conta>/<app> && php artisan ehda:pncp-sync >> /dev/null 2>&1` (caminho exato a confirmar no hPanel).
- Cron de itens, separado (`app/Console/Commands/PncpItems.php`, `ehda:pncp-items`): `* * * * * cd /home/<conta>/<app> && php artisan ehda:pncp-items >> /dev/null 2>&1`. Tem trava própria (`items`), então não espera a carga das listas. Os itens saíram do ciclo de `ehda:pncp-sync`; arquivos continuam lá.

Critérios: os oito itens da seção 8 (Fase 0) do prompt.

### Fase 1 — módulo na empresa (branch `feature/a08-fase-1`)

- Serviço único `PublicNoticeActivation::isActiveFor(Company)`; todas as rotas passam por ele.
- `Module::PublicNotices` com `actions()` = `[View]`; `DefaultRoles::presets()` com exceção para que Gestor e Operador recebam só Ver (o Gestor recebe automaticamente pela regra `actions()`; o Operador precisa de exceção explícita, porque o preset dá Criar e Editar a todo módulo).
- Empresas existentes: o perfil salvo não tem a chave `public_notices`. `PermissionResolver` já nega quando a chave falta (`?? []`), então o módulo fica sem acesso para quem não é Admin. **A confirmar:** o Admin da empresa precisa ter acesso ao módulo por padrão, ou o prompt pede que o Admin libere. Plano: o Admin usa a permissão sem depender da matriz, como em `Role::permissionMatrix`; teste para confirmar.
- Navegação: item bloqueado (sem link) com texto curto, mesmo padrão de `locked()`.
- Busca: `PublicNoticeSearch` com FULLTEXT (MySQL) e `LIKE`-equivalente só em SQLite de teste, atrás de uma classe. Regra de palavras: todas as palavras no objeto **ou** todas em um mesmo item (`item-level` por `EXISTS`). Acentos e maiúsculas tratados com collation `utf8mb4_0900_ai_ci` no MySQL e normalização no SQLite de teste.
- Importação: `PublicNoticeImporter` lê o banco `pncp` antes, depois grava tudo em uma transação no banco principal via `TenderService`. Número de controle já existente → redireciona ao edital.

Critérios: os itens da seção 8 (Fase 1) do prompt.

## 7. Verificação da API (pendente)

- **Não foi possível** chamar `pncp.gov.br` a partir da nuvem: bloqueio do proxy (HTTP 403). Os itens da seção 5.1 do prompt ainda **não foram confirmados** com chamada real. Quando liberado, confirmar: parâmetros obrigatórios, modalidades, formato de datas, paginação, comportamento do 204 e do 429, campos `dataAtualizacao` e `situacaoCompra`.
- Divergências serão registradas aqui antes de programar.
- Caminho para liberar: o host precisa ser permitido no ambiente de nuvem (configuração do ambiente) ou a coleta pode ser testada apenas com respostas gravadas, sem chamada real, até você liberar.

## 8. Testes

- Respostas gravadas da API em `tests/Fixtures/pncp/`; testes nunca acessam a internet (`Http::fake`).
- Segunda conexão SQLite para o banco `pncp`.
- Testes de isolamento empresa A × empresa B em ativação, busca, detalhe e importação.
- Teste de arquitetura: modelos do PNCP na exceção, com motivo.
- Pint, `php artisan test`, Vitest, `composer audit`, `npm audit`.
- Responsividade: 390, 768 e 1440 px nas telas novas.

## 9. Riscos

| Risco | Mitigação |
|---|---|
| API do PNCP instável, lenta ou com 429 sem limite informado | Backoff 2/5/15/30 min, ponto de retomada, intervalo de 5 s, coleta só com a base local |
| API bloqueada no ambiente de nuvem | Testes com respostas gravadas; confirmação real pendente (seção 7) |
| Banco `pncp` acima de 2,9 GB ou limite de 3 GB do plano | Limite configurável, parada da coleta de itens e arquivos, alerta; confirmar limite do plano |
| `migrate:fresh` do banco principal apagar a base do PNCP | Conexão e caminho de migrations separados; teste dedicado |
| Mudança em `Module`/`DefaultRoles` alterar permissões de empresas existentes | Teste de matriz antes e depois; perfis salvos não são reescritos |
| `TenderService` sem teste direto (hotspot) | Teste de caracterização antes de mexer |
| UASG opcional afetar MCP, exportação e formulário | Teste em cada ponto; migration reversível |
| Dados externos maliciosos (links, HTML) | Validação de tipo e tamanho, escape na tela, só `http`/`https` |
| Cron do hPanel com caminho errado | Passo a passo de conferência na entrega da fase 0 |

## 10. Estimativa de custo

Sem valores de tokens confiáveis neste ambiente, a estimativa é por etapa, em relação à última rodada de módulo (ADR-0015):

- **Plano (este documento e ADR-0023):** baixo, concluído.
- **Fase 0:** média. Coletor, cinco migrations, testes com respostas gravadas. Uma revisão única e uma rodada de correção.
- **Medição (24 h):** baixa, relatório.
- **Fase 1:** média-alta. Busca, ativação, importação, UASG opcional, ajustes de permissão. Uma revisão e uma correção.
- **Coleta até 7 dias:** sem custo de desenvolvimento; só monitoramento.

## 11. Decisões que dependem de você (PARADA 1)

1. **Liberar `pncp.gov.br` no ambiente de nuvem** para as chamadas reais de verificação da API, ou aceitar que a Fase 0 seja testada só com respostas gravadas até a sua liberação.
2. **UASG no `down()`:** falhar se houver editais sem UASG (proposta) ou preencher com `000000` após confirmação.
3. **Admin da empresa:** acesso ao módulo quando ativado, sem depender da matriz (proposta), ou só via "Ver" marcado no perfil.
4. **Limite de espaço:** confirmar o limite do seu plano de hospedagem (2,9 GB por padrão, ou 3 GB) e se o banco `pncp` pode ter o mesmo limite.
5. **Caminho do cron:** o caminho exato da aplicação no hPanel, para eu montar a linha final.

## 12. Verificação real da API (28/12/2026, após liberar `pncp.gov.br`)

Chamadas reais feitas: `contratacoes/proposta` (modalidades 4, 6 e 8), `contratacoes/atualizacao`, `itens` e `arquivos`. Tudo respondeu HTTP 200 com JSON.

Divergências registradas (vale o comportamento real):

- **Lista de contratações:** os campos vêm em `camelCase` (`numeroControlePNCP`, `modalidadeId`, `modoDisputaId`, `dataEncerramentoProposta`, `dataAtualizacao`, `situacaoCompraNome`). A lista traz `paginasRestantes`, `totalPaginas` e `totalRegistros`.
- **Sigilo do orçamento:** o campo `orcamentoSigiloso` não aparece na lista. O indicador fica falso até haver fonte confirmada.
- **Valor zero:** `valorTotalEstimado` vem como `0.0` quando não informado. Gravamos como nulo, nunca como zero.
- **Dispensa:** modo de disputa `4` = "Dispensa Com Disputa" (confirmado). Modo `1` é "Aberto", o que não corresponde a dispensa com disputa.
- **Link do PNCP:** não vem no registro. Montamos `https://pncp.gov.br/app/editais/{cnpj}/{ano}/{sequencial}` (derivado; não confirmado como URL pública oficial).
- **Itens e arquivos:** retornam arrays simples, sem envelope de página. Os campos conferidos foram `numeroItem`, `descricao`, `quantidade`, `unidadeMedida`, `valorUnitarioEstimado` (itens) e `titulo`, `tipoDocumentoDescricao`, `url`, `uri` (arquivos).
- **Datas:** vêm sem fuso, como horário de Brasília. Convertidas para UTC no mapeamento.
- **Situação:** `situacaoCompraNome` traz textos como "Revogada". Itens cancelados vêm como "Anulado/Revogado/Cancelado".
- **Volume observado:** 2.176 propostas abertas no pregão eletrônico (modalidade 6) em uma consulta com `dataFinal` em 31/12/2026. Dispensas com disputa: 594.

### 12.1 Achado do teste real

- Sem `pagina` na consulta, a API responde **HTTP 200 com HTML**, não JSON. O coletor agora sempre envia a página (regressão coberta por teste). Com HTML, a resposta vira "inválida" e a execução entra em espera, sem gravar nada.
- Smoke test com o comando, em banco SQLite de teste e API real: 5 chamadas por execução (limite de 50 s e intervalo de 5 s), sem duplicatas (134 licitações, 134 números de controle distintos), retomada pelo ponto salvo.
- Ainda não coletados no teste real: itens e arquivos. As listas de atualização e da carga inicial estavam em andamento. Os campos desses endpoints foram conferidos por chamada real, mas a gravação foi testada com respostas gravadas.

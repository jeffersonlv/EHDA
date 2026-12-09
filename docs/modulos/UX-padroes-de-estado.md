# Padrões de estado e UX do sistema

**Status:** P1 implementado (commit `658ad86`): trava de envio duplo, sessão expirada (419) com volta ao login, estado vazio em Perfis, rascunho local em edital e cotação. P2 implementado: exclusão com desfazer de 8 s (aviso) e 60 s (servidor) em produtos, fornecedores, órgãos, documentos gerais e cotações, com comando `ehda:purge-trash` a cada minuto. Editais, segmentos, simulações, perfis e usuários continuam como antes (ver seção 2.9). Auditoria no navegador (seção 5) ainda não executada.

**Base:** leitura do código em `main` (commit `ad346cf`), em 09/12/2026. Os pontos marcados como "a testar" ainda não foram verificados no navegador; a verificação fica no plano de auditoria (seção 5).

## 1. Resumo

| # | Ponto | Estado hoje | Lacuna principal | Prioridade proposta |
|---|---|---|---|---|
| 1 | Carregando | Quase inexistente | Nenhum spinner, skeleton ou texto "Salvando…" | P1 |
| 2 | Quando não tem nada | Parcial (10 de 11 listagens têm estado vazio; `settings/roles` usa `@forelse` sem `@empty`) | Texto e ação de criação variam por tela | P1 |
| 3 | Aviso de sucesso | Bom | Alguns fluxos respondem sem aviso; texto varia | P2 |
| 4 | Erro claro | Bom para validação e regra de negócio; ruim para sessão expirada (419) | Página 419 genérica, sem caminho de volta ao login | P1 |
| 5 | Erro sensível | Bom | Login e recuperação de senha já são genéricos | Manter |
| 6 | Tentar de novo sem perder o digitado | Parcial | Some em 419 e em arquivo enviado; só funciona bem em validação | P2 |
| 7 | Botão travado (double submit) | Só no cadastro rápido | Os demais formulários não têm trava; criações de nota, fatura e compra podem duplicar | P1 (trava) e P2 (servidor) |
| 8 | Confirmar antes de apagar | Bom | Confirmação nativa (`window.confirm`), sem explicar consequência em todos | P3 |
| 9 | Desfazer após apagar | Não existe | Exclusão é definitiva (sem `SoftDeletes` em nenhum model) | P2, depende de aprovação |
| 10 | Voltar à página após login | Parcial | Funciona no GET; em POST expirado a página pedida se perde | P1 |
| 11 | Conferir o que acontece no erro | Feito neste plano (código); falta teste no navegador | Ver seção 5 | P1 |

## 2. Ponto a ponto

### 2.1 Tela de carregamento

**Hoje.** O sistema é Blade com Alpine, sem SPA. Cada clique de navegação recarrega a página e o navegador mostra o próprio indicador. Não há spinner, skeleton nem `aria-busy` em nenhuma view (busca em `resources/views` e `resources/js`). A única exceção é o cadastro rápido (`resources/js/components.js:724`), que desabilita os botões durante o envio, sem texto de progresso.

**Lacuna.** Em cálculo (calculadora, comparação de cotações) e em envio de arquivo (anexos que os planos de assinatura prevêem, até 2 GB no Diamond), o usuário não vê que algo está acontecendo.

**Padrão proposto.**
- Um atributo Alpine único, `x-busy`, aplicado a todo `<form>` de mutação: desabilita os botões, troca o rótulo para "Salvando…" (texto em `lang/pt_BR`) e marca `aria-busy="true"`. Generaliza o `quickCreate.lock` que já existe.
- Upload: barra de progresso nativa (`progress`) só nos formulários de anexo.
- Telas pesadas (calculadora e comparação): skeleton leve no bloco de resultado, só se a medição mostrar necessidade.

### 2.2 O que mostrar quando não tem nada

**Hoje.** Há um componente `x-empty-state` (`resources/views/components/empty-state.blade.php`) com ícone, título, texto e espaço para ação. É usado em 10 das 11 listagens. Exceção: `settings/roles/index.blade.php` usa `@forelse` sem `@empty`, então a tabela fica vazia sem explicação.

**Lacuna.** Cada tela escreve o título e o texto do jeito dela; nem todas têm botão para criar o primeiro item (conferir na auditoria).

**Padrão proposto.**
- Toda listagem usa `x-empty-state` com três partes: título ("Nenhum fornecedor cadastrado"), uma frase dizendo o que ele é para e o botão de criar, **só se o usuário tiver permissão de criar** (ADR-0012).
- Filtro sem resultado é diferente de lista vazia: texto "Nenhum resultado para estes filtros" com link "Limpar filtros".

### 2.3 Aviso de sucesso

**Hoje.** Bom. São 63 `with('status', …)` no código, exibidos por `<x-flash />` nos layouts `shell` e `guest`. Textos vêm de `lang/pt_BR`.

**Lacuna.** Alguns fluxos voltam para a mesma tela sem aviso (ex.: `ImpersonationController`, retorno de `back()` sem `status`). Textos variam entre "criado", "salvo" e "atualizado" sem regra.

**Padrão proposto.**
- Regra: toda ação que muda dado responde com `status` que cita o objeto ("Fornecedor *X* atualizado").
- Ação que não muda nada: "Nada foi alterado" (já existe em `post_sale.result.flash_unchanged`; replicar).

### 2.4 Mensagem clara quando dá errado

**Hoje.** Três classes de erro, todas com tratamento:
- **Validação:** Laravel devolve à tela com os campos marcados (`x-input-error`) e o valor digitado.
- **Regra de negócio** (último Admin, perfil em uso, exclusão bloqueada, edital com dados): `DeletionBlockedException`, `LastAdminException`, `ProtectedRoleException` voltam com `back()->with('error', …)` (`bootstrap/app.php`). Textos explicam o motivo.
- **Sistema** (500, 503): `errors/500` com "Erro no servidor" e nenhum detalhe técnico (`APP_DEBUG=false`).

**Lacuna.** A mensagem de erro de regra aparece no topo da página, mas não fica perto do campo ou do botão que causou o problema. Erro de sistema não tem código de referência para o usuário informar ao suporte.

**Padrão proposto.**
- Erro de regra: mensagem no topo **e** foco no primeiro campo afetado.
- Erro de sistema: mensagem genérica + código curto (ex.: `Código: 7F3A9`) gravado no log com o mesmo código. O usuário cita o código; ninguém vê a exceção.

### 2.5 Erro sensível à segurança (não expor detalhes)

**Hoje.** Bom e já planejado no sistema:
- Login: "E-mail ou senha incorretos." para qualquer falha de credencial (`lang/pt_BR/auth.php`, `LoginRequest.php:78`). Não diz se o e-mail existe.
- Recuperação de senha: mesma resposta e mesmo tempo para e-mail existente ou não (`QueuedResetPassword`).
- Acesso de suporte e perfis de outra empresa respondem 404 (ADR-0003, SEC-04), sem revelar que o recurso existe.
- Limite de tentativas: mensagem informa só o tempo de espera.

**Padrão proposto.** Manter. Regra escrita: em login, recuperação, convite, MFA futuro e recurso de outra empresa, **nunca** distinguir o motivo na mensagem. Acrescentar essa regra ao `CLAUDE.md` do projeto.

### 2.6 Tentar de novo sem perder o que foi digitado

**Hoje.**
- Validação: Laravel mantém o `old()` em todos os `FormRequest`. Funciona.
- Regra de negócio: `LastAdminException`/`ProtectedRoleException` usam `withInput` (exceto, por design, senhas). `DeletionBlockedException` e `ImpersonationController` **não** mantêm o formulário, mas a maioria dos formulários não é afetada.
- Sessão expirada (419): a página `errors/419` diz "Página expirada. Volte e tente de novo." e não guarda nada. **Tudo que foi digitado se perde.**
- Arquivo: navegador não reenvia arquivo após erro; o usuário precisa anexar de novo (limitação do HTML, não do Laravel).

**Lacuna.** A perda em 419 é o caso mais grave, porque é o de tela longa (edital, nota, fatura).

**Padrão proposto.**
- P1: rascunho local. Formulários longos gravam os campos em `sessionStorage` (sem senha, sem arquivo) a cada alteração e restauram ao voltar. Limpa ao salvar com sucesso.
- P1: na sessão expirada, ver 2.10.
- P2: anexo: aviso antes de sair "Você tem um arquivo anexado que não foi salvo".

### 2.7 Botão travado para não enviar duas vezes

**Hoje.**
- Só o cadastro rápido desabilita botões durante o envio (`components.js:724`).
- Os outros formulários, inclusive criação de nota de empenho, fatura e compra, **não** têm trava. Clique duplo envia duas vezes.
- No servidor, há `lockForUpdate` em serviços de nota, fatura, anexo e resultado, o que protege a **edição** concorrente, mas não impede **duas criações** iguais com dois cliques.

**Padrão proposto.**
- P1 (cliente): `x-busy` em todo formulário de mutação (ver 2.1). Impede o segundo clique.
- P2 (servidor): token de formulário de uso único (`_form_token`, gerado ao abrir o formulário, guardado em cache por 30 min, consumido na primeira gravação). Segunda submissão com o mesmo token responde com o resultado da primeira ou com "Este formulário já foi enviado". Vale para criações de nota, fatura, compra e cotação.

### 2.8 Confirmar antes de apagar

**Hoje.** Bom. `x-confirm-form` (`components/confirm-form.blade.php`) usa `window.confirm` com texto que cita o nome do objeto, em todas as exclusões de que se tem registro: produto, fornecedor, órgão, documento, nota, fatura, compra, perfil, usuário, simulação e cotação. Revogação de token MCP também confirma.

**Lacuna.**
- `window.confirm` é feio, não é acessível de forma consistente e não mostra consequência (ex.: "Também apaga 3 itens e 2 anexos").
- O texto de consequência já existe em edital (`tenders.confirm_delete` com itens e documentos), mas não nas demais telas.

**Padrão proposto.**
- P3: trocar por `<dialog>` nativo com título, consequência em uma frase e dois botões ("Cancelar" focado por padrão, "Excluir" em vermelho). Mesmo componente, mesma chamada.
- Regra: texto de confirmação sempre diz o que se perde.

### 2.9 Desfazer logo após apagar

**Hoje.** Não existe. A exclusão é definitiva: nenhum model usa `SoftDeletes`. Há cascata em nota, fatura e compra (`items()->delete()`), o que torna o desfazer mais difícil.
Já existe um padrão parecido: "Desfazer recebimento" (`post_sale.purchase.undo_received`), que é uma ação reversa explícita, não um desfazer.

**Padrão proposto.**
- Não recomendo aplicar a tudo. Proposta em duas partes:
  1. **Janela de desfazer de 8 segundos** (toast com "Desfazer") só para exclusões que são soft delete: produto, fornecedor, órgão, documento geral, cotação. Exige `deleted_at` nessas tabelas: **mudança de schema**, portanto precisa de aprovação do Jef antes (regra "nenhum módulo novo sem aprovação").
  2. Para notas, faturas e compras (com cascata), manter confirmação forte e sem desfazer, mais o aviso de consequência.
  3. Implementado (P2): soft delete nas cinco tabelas; restauração pela rota `restore` (só quem pode apagar, só da própria empresa, até 60 s); cadastro novo ou editado com o mesmo nome, CNPJ ou UASG apaga de vez a versão na lixeira, porque o índice único do banco não distingue lixeira de ativo; cotação na lixeira segura as chaves de produto, fornecedor, contato e item do edital, e é apagada antes do pai.
  4. Fora do desfazer por enquanto: editais (apagam em cascata), segmentos, simulações, perfis e usuários. Precisam de proposta própria.
- Alternativa mais barata: "Lixeira" com restauração em 30 dias, em vez de toast. Mais trabalho de tela, mesmo schema.

### 2.10 Voltar à mesma página depois de entrar de novo

**Hoje.**
- O login lê `url.intended` e volta à página pedida, desde que seja da área do usuário (`LoginController.php:49-70`, QA-02). Funciona para GET.
- Sessão expirada em POST (ex.: enviar um formulário depois de 120 min parado) cai na página 419. O usuário não é levado ao login e a página pedida não é guardada.
- Senha provisória vencida e usuário desativado redirecionam ao login com mensagem clara (`EnsurePasswordChanged`, `EnsureUserIsActive`).

**Padrão proposto.**
- P1: middleware de 419 para requisições não-GET: se a sessão expirou, redirecionar ao login com mensagem "Sua sessão expirou. Entre de novo para continuar." e guardar `url.intended` da página de origem (referer), **sem** repetir o POST (não é seguro reenviar automaticamente).
- P1: na tela de login, após essa mensagem, o rascunho do 2.6 é restaurado.

### 2.11 Conferir o que acontece hoje quando dá erro

Feito por leitura de código. Itens que precisam de teste no navegador (staging `ehda.uailabs.net`, com conta de demonstração):
- Expirar a sessão em outra aba e enviar um formulário longo.
- Clicar duas vezes em "Salvar" em nota, fatura, compra e cotação; conferir se duplica.
- Excluir item com dependência e ver a mensagem de regra.
- Forçar 500 (ex.: arquivo fora do limite) e ver a página.
- Login com e-mail inexistente e com senha errada: mensagem idêntica?
- Abrir uma página protegida deslogado e conferir o retorno após login.

## 3. Padrão a seguir (resumo)

1. **Formulário:** `x-busy` + rascunho local + token de envio (servidor).
2. **Lista vazia:** `x-empty-state` com título, texto e ação permitida.
3. **Mensagens:** `status` cita o objeto; `error` no topo com foco no campo; erro de sistema com código curto.
4. **Sensível:** nunca distinguir o motivo em login, recuperação, convite e recurso de outra empresa.
5. **Exclusão:** confirmação que diz o que se perde; desfazer só onde houver soft delete.
6. **Sessão:** expirou → login com mensagem, página de origem guardada, rascunho restaurado.

## 4. Prioridade proposta

- **P1 (pequeno e de alto impacto):** `x-busy` em todos os formulários; sessão expirada (419) com volta ao login; rascunho local em formulários longos; `@empty` em `settings/roles`; regra de mensagens escrita no `CLAUDE.md`.
- **P2 (médio):** token de envio no servidor; "nada foi alterado" e status padronizado; soft delete com janela de desfazer em produto, fornecedor, órgão, documento e cotação (**precisa de aval do Jef, há mudança de schema**).
- **P3 (cosmético e de acessibilidade):** `<dialog>` de confirmação; barra de progresso de upload; skeleton na calculadora.

Recomendo começar pelo P1 num módulo pequeno ("A08a"), depois o P2 em outro, para que cada um passe pela revisão única do processo (ADR-0015).

## 5. Plano de auditoria (a fazer antes de implementar)

Roteiro dos itens de 2.11 em staging, com registro de resultado por linha (passou / falhou / comportamento). Estimativa e relatório de consumo seguem a regra do projeto quando for executado.

## 6. Decisões que dependem do Jef

1. Prioridade: aprovar o P1 como próximo passo?
2. Desfazer: janela de 8 s com soft delete (P2), lixeira de 30 dias, ou manter exclusão definitiva?
3. Auditoria em staging: autorizar a execução no navegador (conta de demonstração, sem dados reais)?

# A04 — Planos e assinatura mensal (planejamento)

**Data:** 04/12/2026 · **Última atualização:** 09/12/2026 · **Status:** A04a e A04c entregues (no main); A05 e A06 entregues; **A04b (Stripe) pausado**, último módulo (ADR-0018) · **Decisão de Jef:** Stripe; Silver 1 / Gold 5 / Diamond 15 / IA 15 usuários; dados preservados no downgrade.

> **Leia primeiro (09/12/2026).** Este documento guarda a discussão em ordem cronológica. Quando um item posterior muda um anterior, vale o posterior. A seção 0 diz o que está pronto e o que mudou.

## 0. Estado e decisões vigentes (09/12/2026)

| Parte | Estado | Observação |
|---|---|---|
| A04a: planos, limites, tabela `subscriptions`, resumo por plano | Entregue, no main | Plano manual, sem cobrança automática |
| A04b: Stripe (checkout, portal, webhooks, `past_due` automático) | **Pausado** | Último módulo, depois de A04c, A05 e A06 (ADR-0018). Até lá, plano e assinatura são manuais |
| A04c: MCP do plano IA | Entregue, no main | Ver [A04c](A04c-mcp.md) e ADR-0019 |
| A05: link WhatsApp | Entregue, no main | Ver [A05](A05-link-whatsapp.md) |
| A06: financeiro da plataforma | Entregue, no main | Ver [A06](A06-financeiro-admin.md) |
| A07: OAuth 2.1 para conectar o ChatGPT | No main (commits 9dd18c7 a ffd76d6; revisão em `docs/modulos/A07-revisao.md`) | Plano em `edha/A07-oauth/plano-oauth-mcp.md` |

Decisões que substituem o texto original:
- **Preços:** Silver 49 · Gold 79 · Diamond 99 · IA 159 (itens 16 e 18). Onde a seção 1 ou o item 9 falam em Diamond 89 ou IA 129, vale a tabela do item 18.
- **Teste grátis:** 1 mês no Diamond, sem cartão, um por CNPJ, cai para Silver (item 18). Substitui os 14 dias no Gold da seção 8.
- **Atraso (`past_due`):** 10 dias corridos antes da suspensão (item 16). Substitui os 7 dias da seção 5. Durante o atraso, CSV e MCP ficam bloqueados; o resto do sistema segue normal.
- **Sem cortesia:** o admin da plataforma não concede plano e não rebaixa ninguém (item 16). Substitui a seção 4 (cortesia com `source=manual` sem cobrança). As empresas de hoje são Diamond legado.
- **Criação de empresa:** o plano é obrigatório e a assinatura nasce manual (item 17).
- **Ordem de entrega:** A04a, A04c, A05 e A06 primeiro; A04b por último. A seção 7 deixa de valer para a ordem.

## 1. Os planos

| | **Silver** | **Gold** | **Diamond** | **IA** |
|---|---|---|---|---|
| Usuários ativos | 1 | 5 | 15 | 15 |
| Módulos do sistema | todos | todos | todos | todos |
| Upload de arquivos (documentos, anexos, respostas de orçamento) | **não** | sim | sim | sim |
| Espaço por empresa | — | 500 MB | 2 GB | 2 GB |
| Alertas por e-mail | **não** | **semanal** | **diário** | diário |
| MCP de IA (relatórios e cadastro via IA) | não | não | não | **sim (em breve)** |

Tudo o que não está na tabela é igual em todos os planos: editais, orçamentos, calculadora, pós-venda, margens, perfis e permissões, painel e exportações CSV. A diferença é de capacidade, não de funcionalidade — assim o sistema continua valendo a pena no plano mais barato e o cliente sente que cresce, não que foi mutilado.

## 2. Impacto sutil (requisito de Jef)

- **Nada muda para quem já usa.** Todas as empresas existentes entram como **Diamond**, sem aviso, sem tela nova, sem nada a aceitar.
- **O que o plano não cobre não vira erro, vira ausência.** Sem upload no Silver: a área de anexos não aparece; onde o lugar do arquivo faz falta, uma linha discreta ("Disponível no plano Gold") com link para a página de planos. Nunca um erro vermelho depois de o usuário escolher o arquivo.
- **O limite de usuários aparece antes, não depois.** O botão "Novo usuário" fica desabilitado com a contagem ("5 de 5 usuários"), em vez de recusar no salvar.
- **Só o Admin da empresa vê plano e cobrança.** Operador e Gestor não veem nada disso.
- **Downgrade não apaga nada.** Arquivos continuam visíveis e baixáveis; usuários extras continuam entrando. O plano novo só impede **criar mais**. (Decisão de Jef.)

## 3. Como os limites são aplicados (desenho)

Um único ponto de verdade, `App\Support\Plans\PlanFeatures`, lido a partir de `config/plans.php` (planos como dados, não como `if` espalhado):

```
PlanFeatures::of($company)->maxUsers();        // 1 | 5 | 15
PlanFeatures::of($company)->canUpload();       // bool
PlanFeatures::of($company)->storageBytes();    // 0 | 500MB | 2GB
PlanFeatures::of($company)->digest();          // none | weekly | daily
PlanFeatures::of($company)->mcp();             // bool
```

Pontos de aplicação (todos já existem no código, só ganham a checagem):

| Limite | Onde entra |
|---|---|
| Usuários | `UserService` (criar/ativar) + `UserPolicy`; botão e contagem na tela de Usuários; a criação da empresa com o primeiro Admin não conta como estouro |
| Upload | `DocumentStorage::createWithQuota` (documentos), `AttachmentService` (empenho/NF), `QuoteAnswerService` (resposta de fornecedor) — a cota por empresa deixa de ser fixa em 500 MB e passa a vir do plano |
| E-mail | `ehda:send-digests`: `none` não enfileira; `weekly` envia só na segunda-feira (fuso da empresa); `daily` como hoje |
| MCP | apenas uma bandeira, sem efeito até o módulo existir |

**Regra de ouro:** a checagem é no servidor, nos serviços; a tela só reflete. Teste de arquitetura garantindo que todo ponto de upload passa pelo `PlanFeatures`.

## 4. Banco

Nova tabela `subscriptions` (uma linha corrente por empresa) em vez de colunas soltas em `companies`, para guardar histórico de trocas de plano:

- `company_id`, `plan` (`silver|gold|diamond|ia`), `status` (`trialing|active|past_due|canceled`), `started_at`, `ends_at`, `trial_ends_at`
- `stripe_customer_id`, `stripe_subscription_id`, `current_period_end`
- `source` (`stripe|manual`) — o admin da plataforma pode conceder um plano sem cobrança (cortesia, teste, cliente que paga por fora)
- auditoria de toda troca de plano (quem, quando, de qual para qual)

Empresa sem assinatura = Diamond cortesia (as atuais), marcada `source=manual`.

## 5. Stripe (decisão de Jef)

> **09/12/2026: pausado.** O A04b é o último módulo (ADR-0018). Os riscos da seção 6 continuam valendo para quando a cobrança voltar à pauta.

- **Stripe Checkout + Billing Portal hospedados.** Nenhum dado de cartão passa pelo nosso servidor: o Admin clica em "Assinar", vai para o Stripe, volta. Cancelamento, troca de cartão e segunda via ficam no portal do Stripe. Isso elimina quase todo o peso de segurança (PCI SAQ-A).
- **Webhooks** (`checkout.session.completed`, `customer.subscription.updated/deleted`, `invoice.payment_failed`) em rota pública com verificação de assinatura, idempotência por `event.id` e fila. Só o webhook muda o estado da assinatura — nunca o retorno do navegador.
- **Falta de pagamento:** `past_due` → o sistema continua normal por **7 dias** (aviso só para o Admin) → depois suspende a empresa, reaproveitando a suspensão que já existe no /admin. Nada é apagado.
- **Modo de teste primeiro:** homologação usa as chaves de teste e os cartões de teste do Stripe; produção só depois do fluxo completo validado.

## 6. Riscos que Jef precisa pesar (cliente brasileiro, conta irlandesa)

1. **Cartão internacional.** Cobrança fora do Brasil cai como compra internacional: IOF (~4,38%), variação cambial e recusa frequente de cartões brasileiros não habilitados. Para cliente PJ no Brasil, isso derruba conversão.
2. **PIX e boleto exigem Stripe Brasil** (entidade brasileira). Com conta irlandesa, na prática só cartão.
3. **Nota fiscal e tributos.** Vender SaaS para empresa brasileira tem obrigação fiscal; quem emite e em que país precisa de orientação contábil. Não é decisão de TI.
4. **Moeda.** Cobrar em BRL com conta EU é possível, mas com spread; em EUR, o cliente sente o câmbio.

**Minha recomendação como diretor:** começar com **A04a sem cobrança** (planos, limites e telas), vender manualmente e, em paralelo, você decidir com um contador se o Stripe irlandês serve ou se vale uma conta brasileira (Stripe Brasil, Asaas, Mercado Pago). O A04b (Stripe) é o mesmo trabalho depois, e o A04a já permite cobrar por fora desde o primeiro cliente.

## 7. Execução proposta (superada pela seção 0)

| Lote | O que | Estimativa |
|---|---|---|
| **A04a** | `config/plans.php`, `PlanFeatures`, tabela `subscriptions`, aplicação dos 4 limites, digest semanal, tela "Plano" (Admin), plano no /admin da plataforma (conceder/trocar, auditado), grandfathering | **US$6–8** |
| **A04b** | Stripe Checkout + portal + webhooks + `past_due`/suspensão + página de planos com preços | **US$8–12** |
| **A04c** | MCP de IA (token por empresa, escopo por permissão, limites, auditoria, só leitura primeiro) | **US$10–15**, depois |

## 8. Perguntas abertas para Jef

1. **Preços e moeda** de cada plano (BRL ou EUR) — ainda "preço 1" no pedido.
2. **Teste grátis?** Sugiro 14 dias no Gold, sem cartão, caindo para Silver no fim.
3. **Ciclo:** mensal só, ou mensal e anual com desconto (2 meses grátis é o padrão)?
4. **Quem recebe a cobrança:** o Admin da empresa, ou um e-mail financeiro à parte no cadastro?
5. **Silver sem e-mail:** o resumo some por completo, ou mando um por semana só com "você tem N pendências" para manter o hábito? (eu manteria algo)

## 9. Respostas de Jef (04/12/2026)

**Preços, em R$ (real brasileiro):** Silver 49 · Gold 79 · Diamond 89 · IA 129, por mês.

**Ciclos:** mensal, trimestral, semestral e anual. Desconto proposto pelo diretor (a confirmar): 5% no trimestral, 10% no semestral e **2 meses grátis** no anual (paga 10, leva 12).

| Plano | Mensal | Trimestral | Semestral | Anual |
|---|---|---|---|---|
| Silver | 49 | 140 (46,67/mês) | 265 (44,17/mês) | 490 (40,83/mês) |
| Gold | 79 | 225 (75,00/mês) | 427 (71,17/mês) | 790 (65,83/mês) |
| Diamond | 89 | 254 (84,67/mês) | 481 (80,17/mês) | 890 (74,17/mês) |
| IA | 129 | 368 (122,67/mês) | 697 (116,17/mês) | 1.290 (107,50/mês) |

São 16 preços no Stripe (4 planos × 4 ciclos), mais o modo de teste. Troca de ciclo e de plano no meio do período fica a cargo do Stripe (proration), que é o comportamento padrão dele.

**Teste grátis:** 1 mês. Decisões do diretor: o teste é no **Diamond** (o cliente sente o produto inteiro), **sem pedir cartão**, e ao terminar **cai para Silver** em vez de bloquear — pela regra do item 2, nada é apagado e nenhum usuário perde acesso; só não dá para criar mais nem subir arquivos. Um teste por CNPJ.

**Cobrança:** o Stripe envia recibo e fatura para o e-mail informado no checkout, que vem preenchido com o do Admin da empresa e pode ser trocado lá (financeiro). O sistema não envia cobrança nem guarda cartão.

**Silver sem e-mail:** confirmado por Jef, nenhum e-mail de alerta. Quem quiser saber as pendências entra no sistema. (O resumo por e-mail passa a ser o argumento de venda do Gold.)

## 10. Observação do diretor sobre a tabela de preços

**Gold (79) e Diamond (89) estão a 12,7% de distância** para uma diferença grande de entrega: 3× mais usuários, 4× mais espaço e alerta diário em vez de semanal. Na prática quase todo cliente que cabe no Gold vai pagar os R$ 10 a mais e assinar o Diamond — e o Gold vira uma vitrine que ninguém compra. Três saídas, em ordem de preferência:

1. **Afastar os dois:** Gold 79 e Diamond 119 (ou 129), com o IA acima disso.
2. **Aproximar por baixo:** Gold 69 e Diamond 89.
3. **Deixar como está de propósito**, usando o Gold como isca e o Diamond como destino — é uma tática válida, desde que seja escolha e não acidente.

Em qualquer caso, **o IA a 129 fica perto demais do Diamond a 89** para o que ele é: o MCP é o recurso mais caro de construir e manter (consumo de IA por cliente). Eu o colocaria em 199, ou cobraria por uso.

Decisão de Jef pendente — não bloqueia o A04a, porque os preços só entram no A04b (Stripe).

## 11. Estratégia: o plano IA é o destino (Jef, 04/12/2026)

A escada de planos existe para levar o cliente ao plano IA. Isso muda o desenho em três pontos.

### 11.1 Quem paga os tokens — a decisão que define a margem

Há dois produtos possíveis sob o mesmo nome:

- **(a) MCP: o cliente conecta a IA dele** (Claude, ChatGPT) ao EHDA. Nós expomos um servidor MCP com token por empresa; os tokens de IA são pagos pela assinatura de IA **do cliente**. Nosso custo marginal é quase zero — só servidor e suporte. **R$ 129 é seguro, e até sobra margem.**
- **(b) IA embutida: relatórios gerados pelo servidor** com a nossa chave de API. Aí **nós** pagamos por uso, e um cliente pesado pode custar mais do que paga. A R$ 129 só fecha com teto de uso (N operações/mês, depois pacote extra ou limite).

O pedido de Jef ("um mcp para conectar com ia") é o (a). **Recomendo fixar o (a) como o plano IA** e tratar o (b), se vier, como pacote separado com franquia. Decisão a confirmar.

### 11.2 A escada deve apontar para o IA

- **O plano IA aparece para todos**, desde o Silver: item "Conectar IA" visível e bloqueado no menu, com uma linha do que ele faz. Vitrine permanente, sem incomodar.
- **No teste de 1 mês, o IA entra junto, em modo leitura.** O cliente sente o produto completo e sabe o que perde ao cair para o Silver. É o maior gatilho de conversão que existe aqui.
- **Amostra no Diamond:** um relatório gerado por IA por mês, dentro do sistema, como demonstração — só se a decisão 11.1 for (b) ou se houver uma franquia pequena nossa para isso.

### 11.3 Preços, relidos com esse objetivo

Com o IA como destino, a compressão Gold/Diamond atrapalha: o cliente sobe de 79 para 89, sente que já está no topo e para ali. A escada precisa de um degrau claro antes do salto final:

| | Hoje | Proposta do diretor |
|---|---|---|
| Silver | 49 | 49 |
| Gold | 79 | 79 |
| Diamond | 89 | **99** |
| IA | 129 | **129** |

Assim cada degrau tem sentido (49 → 79 → 99 → 129, +30 / +20 / +30), o Diamond deixa de ser "o Gold por mais 10" e o salto para o IA fica em 30% sobre o Diamond — pequeno diante de conectar a própria IA ao sistema. Se o MCP for mesmo o modelo (a), **129 está barato**: dá para subir depois, nunca descer.

**Decisão de Jef pendente:** confirmar (a) ou (b) em 11.1 e o preço do Diamond. Nenhuma das duas bloqueia o A04a.

## 12. Decisão de Jef (04/12/2026)

**11.1: opção (a).** O plano IA é o **MCP**: a empresa conecta a própria IA (Claude, ChatGPT) ao EHDA, com token por empresa; os tokens são pagos pela assinatura de IA do cliente. Nenhuma chamada de IA sai do nosso servidor e nenhuma chave de IA nossa entra no produto — custo marginal quase zero. A opção (b) (relatórios gerados pelo servidor) fica fora do escopo; se um dia entrar, será pacote separado com franquia.

Consequências para o A04c: o módulo é um **servidor MCP** com autenticação por token da empresa, escopo preso às permissões do usuário dono do token (ADR-0012), isolamento por empresa (ADR-0003), limites de requisição e auditoria de tudo o que a IA ler ou gravar. Leitura primeiro; escrita depois, com confirmação.

**Status: nada começa agora.** O A04 inteiro (a, b e c) fica aguardando o aval de Jef. Preço do Diamond (89 ou 99) segue em aberto e não bloqueia nada.

## 13. Regras normativas (RA)

Numeradas para o dev implementar e a revisão conferir uma a uma. Toda regra vale **no servidor**; a tela apenas reflete.

### 13.1 Qual é o plano da empresa

- **RA1** — Uma empresa tem no máximo **uma assinatura corrente**. Sem nenhuma, o plano efetivo é **Diamond cortesia** (`source=manual`): é assim que as empresas de hoje continuam intactas.
- **RA2** — Plano efetivo por status: `trialing` e `active` ⇒ o plano contratado; `past_due` ⇒ **mantém o plano** por 7 dias corridos a partir da falha; `canceled` ou fim do período ⇒ **Silver**. Nunca bloqueio de acesso por plano — só redução de capacidade.
- **RA3** — Passados os 7 dias de `past_due`, a empresa é **suspensa** pelo mecanismo que já existe no /admin (ADR-0016). Suspensão é outra coisa que downgrade: ninguém entra, nada é apagado, e pagar reativa.
- **RA4** — O estado da assinatura só muda por **webhook do Stripe** ou por **ação do admin da plataforma**. O retorno do navegador depois do checkout nunca altera estado: ele só mostra "estamos confirmando".
- **RA5** — Uma concessão manual do admin da plataforma (cortesia, cliente que paga por fora) prevalece enquanto vigente, exige motivo e fica auditada. Ela não cancela a assinatura no Stripe: se existirem as duas, vale a de maior capacidade, para nunca tirar do cliente algo que ele está pagando.
- **RA6** — Toda troca de plano é auditada: quem, quando, de qual plano para qual, por qual origem (`stripe` ou `manual`).

### 13.2 Limite de usuários

- **RA7** — O limite conta **usuários ativos da empresa**. O admin da plataforma não conta. Não existe convite pendente no sistema (o usuário nasce com senha provisória), então contagem = usuários ativos.
- **RA8** — Com o limite cheio: **criar** e **reativar** ficam bloqueados; **desativar** e **excluir** sempre podem. A verificação é dentro da transação, com trava na empresa, para dois Admins criando ao mesmo tempo não furarem o limite.
- **RA9** — Downgrade **não desativa ninguém** (decisão de Jef). Com mais ativos que o limite, só não dá para criar nem reativar, até caber.
- **RA10** — A criação da empresa com o seu primeiro Admin nunca é bloqueada, nem no Silver.
- **RA11** — A proteção do último Admin (M6b) está acima de tudo: nenhuma regra de plano pode deixar a empresa sem Admin ativo.

### 13.3 Arquivos

- **RA12** — Plano sem upload ⇒ **nenhum** ponto de envio funciona: documentos, anexo do empenho, anexo da NF e arquivo na resposta de orçamento. Ler, baixar e excluir continuam sempre.
- **RA13** — A cota por empresa passa a vir do plano (hoje é fixa em 500 MB). Uso acima da cota após um downgrade **não apaga nada**: só impede novos envios.
- **RA14** — Substituir um arquivo por outro é permitido se o resultado couber na cota (a conta de "liberado menos novo" já existe no `DocumentStorage`).
- **RA15** — A verificação é no serviço, antes de gravar o arquivo e antes de criar o registro; a tela esconde o que não cabe, mas nunca é a única barreira.

### 13.4 Alertas por e-mail

- **RA16** — `none` (Silver): o comando nem enfileira. `weekly` (Gold): envia **apenas na segunda-feira**, no fuso da empresa, na mesma janela de hoje. `daily` (Diamond e IA): como hoje.
- **RA17** — A preferência do usuário continua valendo por cima: desligado é desligado, em qualquer plano.
- **RA18** — Mudança de plano no meio da semana não gera envio extra nem perde o da semana. A regra é só "hoje é dia de envio e ainda não enviei hoje", com a idempotência que já existe.
- **RA19** — No Silver a tela de preferências de alerta não aparece.

### 13.5 Visibilidade e tom

- **RA20** — Plano, preço e cobrança: **só o Admin da empresa**. Operador e Gestor nunca veem valor, status de pagamento nem aviso de atraso.
- **RA21** — O que o plano não cobre **não vira erro**: some da tela ou vira uma linha discreta com link. Nenhum 403 ou 500 na jornada normal — um 403 aqui é falha de implementação, não "segurança".
- **RA22** — O plano IA aparece bloqueado para todos, como vitrine (item 11.2).
- **RA23** — Durante o acesso de suporte (ADR-0016) nenhuma rota de plano ou cobrança funciona. Já vale pela regra de negar por padrão; fica registrado para o teste de arquitetura classificar as rotas novas.

### 13.6 Teste grátis

- **RA24** — 1 mês no **Diamond**, sem cartão, **um por CNPJ**: o histórico de assinaturas impede um segundo teste, mesmo depois de cancelar e voltar.
- **RA25** — Fim do teste sem assinatura ⇒ **Silver**, sem apagar nada (RA9 e RA13).
- **RA26** — Assinar durante o teste não encurta o teste: a cobrança começa no fim do mês gratuito (o Stripe cuida disso), e o plano assinado passa a valer na hora se for maior que o Diamond.

### 13.7 Stripe (A04b)

- **RA27** — Nenhum dado de cartão passa pelo servidor; nenhum segredo em log.
- **RA28** — Webhook: assinatura verificada, idempotente por `event.id`, processado em fila. Evento repetido não duplica efeito.
- **RA29** — Webhook de empresa desconhecida responde 200 e registra, mas **nunca cria** empresa nem assinatura.
- **RA30** — Preço e ciclo **nunca vêm do navegador**: o servidor escolhe o `price_id` a partir do par (plano, ciclo) definido em `config/plans.php`.

## 14. Testes obrigatórios

Mesma régua dos outros módulos: um teste por regra, mais os de borda. Quem implementa não pode marcar o lote como pronto sem todos.

### 14.1 Unitários, dirigidos por fixture (gerada pelo diretor, fora do código do dev)

`tests/Fixtures/plan-cases.json`, dois grupos:

- **`plan_resolution`** — entrada (status, plano, `source`, `trial_ends_at`, `current_period_end`, "agora") → plano efetivo e se está suspensa. Casos: cada status; `past_due` no dia 6 e no dia 8; assinatura expirada; sem assinatura; manual + Stripe ao mesmo tempo (vence a maior, RA5); trial terminando hoje no fuso da empresa.
- **`plan_limits`** — plano → usuários, upload permitido, bytes de cota, cadência de e-mail, MCP. Cobre os 4 planos mais o "sem assinatura".

### 14.2 Usuários (feature)

1. Criar o 2º usuário no Silver é bloqueado; no Gold o 6º; no Diamond o 16º.
2. A mensagem é de limite, não de permissão, e o botão já vem desabilitado com a contagem.
3. Dois pedidos simultâneos de criação não furam o limite (trava; **repetir no MySQL da homologação**, como nos outros testes de concorrência).
4. Desativar e excluir funcionam com o limite cheio; reativar é bloqueado.
5. Downgrade com 4 ativos no Silver: os 4 continuam entrando e trabalhando.
6. A criação da empresa com o primeiro Admin passa em qualquer plano.
7. O último Admin segue protegido mesmo com limite estourado.
8. O limite da empresa A não interfere na B.

### 14.3 Arquivos (feature)

9. No Silver, os **quatro** pontos de envio recusam no servidor, mesmo com requisição forjada direto na rota.
10. No Silver, a área de anexo não é renderizada em nenhuma das telas (HTML sem o campo).
11. Download, visualização e exclusão continuam no Silver.
12. Cota do Gold (500 MB) e do Diamond (2 GB) respeitadas; um byte acima recusa.
13. Downgrade com 300 MB usados no Silver: arquivos acessíveis, envio recusado.
14. Substituir por arquivo menor é aceito quando o resultado cabe.
15. **Arquitetura:** todo ponto que grava arquivo passa pelo `PlanFeatures` (falha se alguém criar um novo ponto sem a checagem).

### 14.4 E-mail (feature)

16. Silver: o comando não enfileira nada.
17. Gold: envia na segunda-feira no fuso da empresa; terça, quarta e domingo não enviam.
18. Diamond: envia todo dia.
19. Preferência desligada do usuário vence o plano.
20. Troca de plano no meio da semana não duplica nem some com o envio.
21. Rodar o comando duas vezes no mesmo dia envia uma vez só (idempotência já existente, revalidada).

### 14.5 Tela e tom (feature)

22. Operador e Gestor não veem plano, preço nem aviso de atraso em nenhuma tela.
23. Nenhuma rota da jornada normal devolve 403 por causa de plano (varredura).
24. O item do plano IA aparece bloqueado em todos os planos.
25. As rotas de plano e cobrança respondem 403 durante o acesso de suporte.

### 14.6 Stripe (A04b, com o cliente do Stripe simulado)

26. Webhook com assinatura inválida: 400 e nenhum efeito.
27. O mesmo `event.id` duas vezes: um efeito só.
28. `invoice.payment_failed` → `past_due`; no 8º dia a empresa é suspensa; pagamento reativa.
29. `customer.subscription.deleted` → Silver, sem apagar dados.
30. Webhook de empresa desconhecida: 200, registro, nenhuma criação.
31. Checkout forjado com outro `price_id` ou outro plano no corpo não muda nada (o servidor resolve o preço, RA30).
32. Segundo teste grátis para o mesmo CNPJ é recusado.
33. Nenhum log contém chave, assinatura de webhook ou dado de cartão.
34. Toda troca de plano gerou linha de auditoria com origem e valores de antes e depois.

### 14.7 Dados de demonstração

35. O seeder passa a ter as duas empresas em planos diferentes (A no Diamond, B no Gold), para a homologação mostrar as duas realidades ao cliente.

## 15. Perguntas que ainda ficam abertas

1. Preço do Diamond: 89 como está ou 99 (item 11.3).
2. RA5 (manual + Stripe ao mesmo tempo): vale a maior capacidade, como propus, ou o manual sempre vence?
3. RA3: 7 dias de tolerância antes de suspender está bom, ou prefere 10/15?

## 16. Decisões de Jef sobre as perguntas abertas (07/12/2026)

**1. Preço do Diamond: 99.** A tabela passa a ser **Silver 49 · Gold 79 · Diamond 99 · IA 129** (degraus de +30, +20, +30). Os ciclos do item 9 seguem a mesma regra de desconto; os valores do Diamond passam a 282 (trimestral), 535 (semestral) e 990 (anual).

**2. Não existe cortesia. RA5 cai.** O plano vem da assinatura; o admin da plataforma não concede plano de graça e **não rebaixa ninguém**. Quem é Diamond permanece Diamond. As empresas de hoje continuam Diamond permanentemente (legado), sem assinatura e sem cobrança, até que Jef decida outra coisa caso a caso.

> **Consequência a confirmar com Jef:** sem concessão manual e sem o Stripe no ar (lote A04a sozinho), toda empresa fica Diamond para sempre e os planos não têm como ser exercidos. Proposta do diretor, para não travar a venda antes do Stripe: o admin da plataforma mantém **"definir plano"** como ação operacional, auditada, com duas travas — só funciona quando **não há assinatura ativa no Stripe**, e **nunca rebaixa** uma empresa legado. Não é cortesia: é o registro de um plano vendido por fora enquanto a cobrança automática não existe.

**3. Tolerância de 10 dias, com degradação visível.** Substitui a RA3 e acrescenta as regras abaixo.

### Regras novas

- **RA3 (revista)** — `past_due` mantém o plano por **10 dias corridos** a partir da falha. No 11º dia a empresa é suspensa pelo mecanismo do /admin. Pagar reativa; nada é apagado.
- **RA31** — Durante o `past_due`, uma **faixa fixa no topo, logo abaixo do menu**, lembra que há um pagamento pendente, com o link para o portal do Stripe. Ela não cobre o conteúdo nem a barra do celular (mesmo cuidado da faixa de suporte do ADR-0016).
- **RA32** — Durante o `past_due` ficam **bloqueadas as exportações CSV** (todas: cadastros, editais, orçamentos, simulações e pós-venda) e **o MCP do plano IA** (quando existir). Todo o resto do sistema funciona normalmente: ninguém fica impedido de trabalhar, só de levar os dados embora enquanto deve.
- **RA33** — A faixa com valor, data e link de pagamento é **só para o Admin da empresa** (RA20 continua valendo). Operador e Gestor não veem cobrança: para eles, o botão de exportar aparece desabilitado com "Temporariamente indisponível — fale com o administrador da empresa".
- **RA34** — Sair do `past_due` (pagamento confirmado por webhook) remove a faixa e devolve exportação e MCP na mesma hora, sem precisar sair e entrar.

### Testes acrescentados

36. Com `past_due`, as **cinco** rotas de exportação CSV recusam no servidor, inclusive com requisição forjada, e o MCP recusa o token.
37. Com `past_due`, o restante do sistema funciona: criar edital, orçamento, simulação, empenho, compra e NF, e subir arquivo dentro da cota.
38. A faixa aparece para o Admin com valor e link; não aparece para Operador nem Gestor, que veem só o botão desabilitado.
39. No 10º dia ainda funciona; no 11º a empresa está suspensa.
40. Webhook de pagamento confirmado: faixa some, exportação e MCP voltam na mesma requisição seguinte.
41. A faixa não quebra o layout em 390 px nem cobre o menu (captura nos dois tamanhos).

## 17. Plano na criação da empresa (Jef, 07/12/2026)

**Decisão:** novas empresas podem ser criadas em qualquer plano, sem Stripe. Isso resolve a lacuna do item 16: a venda acontece antes de a cobrança automática existir.

- **RA35** — O plano é **campo obrigatório na criação da empresa** pelo admin da plataforma (sem padrão, para ninguém nascer no Diamond por descuido). A assinatura nasce com `source=manual`, `status=active`, sem data de fim.
- **RA36** — Depois de criada, o admin da plataforma pode **subir** o plano de uma empresa manual (o cliente passou a pagar mais), auditado. **Nunca descer** — segue valendo a decisão do item 16.
- **RA37** — Plano manual não expira sozinho. Se o cliente parar de pagar uma venda feita por fora, a ferramenta é a **suspensão** no /admin, não o rebaixamento: ninguém entra, nada é apagado, e reativar devolve tudo.
- **RA38** — Se uma empresa de plano manual assinar pelo Stripe, a assinatura do Stripe **passa a ser a fonte da verdade** e encerra a linha manual (auditado). Se o plano escolhido no checkout for menor, a capacidade cai — mas aí é escolha do próprio cliente, feita por ele, e não uma redução imposta pelo sistema. *(Decisão do diretor; avisar na tela de planos antes de confirmar.)*
- **RA39** — Empresas legado (as de hoje) continuam Diamond e não podem ser rebaixadas por nenhuma das ações acima.

### Testes acrescentados

42. Criar empresa sem escolher plano é recusado; criar em cada um dos quatro planos funciona e já aplica os limites na primeira tela.
43. Subir o plano manual de Silver para Gold é permitido e auditado; descer de Gold para Silver é recusado.
44. Empresa manual que assina no Stripe passa a seguir o Stripe, com a linha manual encerrada e auditada.
45. Empresa legado continua Diamond depois de qualquer tentativa de alteração.
46. Suspender e reativar uma empresa de plano manual não altera o plano dela.

## 18. Descontos, teste e preço do IA (Jef, 07/12/2026)

**Decisões:**
1. **Descontos por ciclo aprovados:** 5% no trimestral, 10% no semestral e 2 meses grátis no anual (paga 10, leva 12).
2. **Teste grátis aprovado como proposto:** 1 mês no Diamond, **sem cartão**, um por CNPJ, caindo para Silver no fim (RA24).
3. **Plano IA sobe para R$ 159** (era 129). Degraus finais: 49 → 79 → 99 → 159 (+30 / +20 / +60).

**Tabela final de preços (R$):**

| Plano | Mensal | Trimestral | Semestral | Anual |
|---|---|---|---|---|
| Silver | 49 | 140 | 265 | 490 |
| Gold | 79 | 225 | 427 | 790 |
| Diamond | 99 | 282 | 535 | 990 |
| IA | 159 | 453 | 859 | 1.590 |

Valores arredondados para o real inteiro; o Stripe terá 16 preços cadastrados, um por plano e ciclo. Esta tabela substitui a do item 9 e os valores do IA nos itens 11 e 12 (onde se lê 129, vale 159).

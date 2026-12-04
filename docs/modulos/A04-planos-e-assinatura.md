# A04 — Planos e assinatura mensal (planejamento)

**Data:** 04/12/2026 · **Status:** PLANO, nada implementado · **Decisão de Jef:** Stripe; Silver 1 / Gold 5 / Diamond 15 / IA 15 usuários; dados preservados no downgrade; plano IA só reservado.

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

## 7. Execução proposta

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

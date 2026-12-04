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

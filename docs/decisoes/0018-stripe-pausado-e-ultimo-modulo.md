# ADR-0018: Stripe (A04b) pausado e último módulo

- **Status:** Aceita
- **Data:** 2026-12-09

## Contexto

O A04b (Stripe: checkout, portal, webhooks e suspensão automática) estava previsto como segundo lote do pacote de planos (A04, seção 7). Antes de implementar, há decisões de cobrança em aberto para um cliente brasileiro com conta irlandesa: IOF e variação cambial no cartão internacional, PIX e boleto só com Stripe Brasil, nota fiscal e moeda (A04, seção 6).

## Decisão

- O **A04b fica pausado**.
- Ele será o **último módulo** implementado, depois de A04c, A05 e A06 (estes já estão no main).
- Até lá, plano e assinatura são **manuais** (ADR-0017). O admin da plataforma define o plano na criação e pode subir o plano de uma empresa.
- A escolha do provedor de cobrança (Stripe com conta irlandesa, Stripe Brasil, Asaas, Mercado Pago) fica para quando o A04b voltar.
- Motivo: Jef ainda não tem conta no Stripe. Os riscos que ele já pesou estão na seção 6 do A04.

## Alternativas consideradas

- **Implementar o Stripe agora, como planejado em 04/12:** adiado. Os riscos de cobrança ainda não têm decisão.
- **Trocar de provedor já:** não decidido. Depende de contador e de decisão fiscal.

## Consequências

- O A06 mostra o financeiro com dados das assinaturas manuais. O dado automático do Stripe (taxas e pagamentos recebidos) entra só com o A04b.
- Vendas dependem de registro manual pelo admin da plataforma.
- Quando o A04b voltar, precisa de uma decisão de provedor e conta, com ADR próprio.

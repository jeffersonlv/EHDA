# ADR-0007: Calculadora de precificação como ferramenta de simulação

- **Status:** Aceita (fórmula aprovada por Jef em 2026-11-27)
- **Data:** 2026-11-27

## Contexto

Antes de negociar, a empresa precisa saber se o preço compensa considerando tributo, frete e margem.

## Decisão

A calculadora é uma simulação, não cria orçamento nem compra. Entradas: preço (custo do fornecedor), % tributo, frete e % margem. Saída: valor final, margem líquida e o veredito "compensa / não compensa". Pode partir de um orçamento ou ser avulsa, e pode ser salva.

Fórmula aprovada: valor final = (custo + frete) ÷ (1 − % tributo − % margem). O veredito compara a margem líquida no preço de referência do edital com a margem desejada; sem preço de referência, não há veredito.

## Alternativas consideradas

- Calcular só dentro do orçamento: perde o uso avulso.

## Consequências

- A fórmula aparece na tela da calculadora como referência visual ("Como o cálculo é feito"), com o exemplo calculado.
- Testes unitários cobrem a fórmula, incluindo o caso inválido % tributo + % margem ≥ 100% (erro de validação).

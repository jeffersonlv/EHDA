# Decisões de desenvolvimento (ADRs)

Cada decisão relevante do EHDA fica registrada aqui, uma por arquivo, no formato do [`TEMPLATE.md`](TEMPLATE.md).

## Como usar

- **Aceita:** vale como regra. A spec e o desenvolvimento seguem o que está escrito.
- **Proposta:** ainda precisa de aprovação. Não implementar antes de virar "Aceita".
- **Substituída por ADR-NNNN:** histórico. Uma decisão nunca é apagada; quando muda, um novo ADR a substitui.
- Para propor uma decisão nova: copie o template, use o próximo número livre e adicione uma linha na tabela abaixo.

## Índice

| ADR | Decisão | Status |
|---|---|---|
| [0001](0001-registrar-decisoes-de-desenvolvimento-como-adrs.md) | Registrar decisões de desenvolvimento como ADRs | Aceita |
| [0002](0002-stack-igual-ao-photo-party.md) | Stack igual à do Photo Party (Laravel 13 + Blade/Alpine) | Aceita |
| [0003](0003-multi-empresa-com-isolamento-por-company-id.md) | Multi-empresa com isolamento por `company_id` (padrão Photo Party) | Aceita |
| [0004](0004-atualizacao-automatica-do-status-do-edital-na-data-da-sessao.md) | Atualização automática do status do edital na data da sessão | Aceita |
| [0005](0005-fornecedor-com-varios-contatos-1-n.md) | Fornecedor com vários contatos (1:N) | Aceita |
| [0006](0006-documentacoes-gerais-e-especificas-no-mesmo-cadastro.md) | Documentações gerais e específicas no mesmo cadastro | Aceita |
| [0007](0007-calculadora-de-precificacao-como-ferramenta-de-simulacao.md) | Calculadora de precificação como simulação | Aceita (fórmula a validar) |
| [0008](0008-orcamento-com-data-de-solicitacao-em-uma-tabela-unica.md) | Orçamento com data de solicitação, em tabela única | Proposta (data de solicitação: aceita) |
| [0009](0009-interface-responsiva-sem-perda-de-informacao.md) | Interface responsiva sem perda de informação | Aceita |
| [0010](0010-resultado-do-edital-por-edital-inteiro-ou-por-item.md) | Resultado do edital: por edital ou por item | **Proposta — bloqueia o pós-venda** |
| [0011](0011-identidade-visual-verde-no-tom-do-palmeiras.md) | Identidade visual: verde no tom do Palmeiras | Aceita (implementação depois) |
| [0012](0012-perfis-de-acesso-fixos-admin-gestor-e-operador.md) | Perfis de acesso fixos: Admin, Gestor e Operador | Proposta |
| [0013](0013-suposicoes-de-ux-para-o-mvp.md) | Suposições de UX para o MVP | Proposta |
| [0014](0014-hospedagem-hostinger-sem-servicos-externos.md) | Hospedagem no Hostinger, sem serviços externos | Aceita |
| [0015](0015-processo-de-desenvolvimento-com-agentes-especializados.md) | Processo de desenvolvimento com agentes especializados | Aceita |

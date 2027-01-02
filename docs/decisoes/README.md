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
| [0007](0007-calculadora-de-precificacao-como-ferramenta-de-simulacao.md) | Calculadora de precificação como simulação | Aceita |
| [0008](0008-orcamento-com-data-de-solicitacao-em-uma-tabela-unica.md) | Orçamento com data de solicitação, em tabela única | Aceita |
| [0009](0009-interface-responsiva-sem-perda-de-informacao.md) | Interface responsiva sem perda de informação | Aceita |
| [0010](0010-resultado-do-edital-por-item.md) | Resultado do edital por item | Aceita |
| [0011](0011-identidade-visual-verde-no-tom-do-palmeiras.md) | Identidade visual: verde no tom do Palmeiras | Aceita (implementada: M7, tokens em `resources/design/tokens.json`) |
| [0012](0012-perfis-da-empresa-e-permissoes-por-modulo.md) | Perfis da empresa e permissões por módulo, com ajuste individual | Aceita |
| [0013](0013-suposicoes-de-ux-para-o-mvp.md) | Suposições de UX para o MVP | Aceita |
| [0014](0014-hospedagem-hostinger-sem-servicos-externos.md) | Hospedagem no Hostinger, sem serviços externos | Aceita |
| [0015](0015-processo-de-desenvolvimento-com-agentes-especializados.md) | Processo de desenvolvimento com agentes especializados | Aceita |
| [0016](0016-acesso-de-suporte-da-plataforma.md) | Manutenção e acesso de suporte pelo admin da plataforma | Aceita |
| [0017](0017-planos-e-limites-por-assinatura.md) | Planos e limites por assinatura (manual até o Stripe) | Aceita |
| [0018](0018-stripe-pausado-e-ultimo-modulo.md) | Stripe (A04b) pausado e último módulo | Aceita |
| [0019](0019-mcp-com-token-pessoal-e-escrita-em-duas-etapas.md) | MCP com token pessoal e escrita em duas etapas | Aceita |
| [0020](0020-oauth-no-mcp-para-chatgpt.md) | OAuth 2.1 no MCP para conectar o ChatGPT (A07) | Aceita |
| [0021](0021-avisos-web-push-de-sessao.md) | Avisos de sessão por Web Push | Aceita |
| [0022](0022-analises-de-faturamento-no-painel.md) | Análises de faturamento dentro do painel | Aceita |
| [0023](0023-licitacoes-abertas-pncp.md) | Licitações abertas do PNCP como módulo pago | Aceita |
| [0024](0024-busca-de-itens-sob-demanda.md) | Busca de itens sob demanda ao clicar (altera D10 do ADR-0023) | Aceita |
| [0025](0025-comparacao-itens-pncp-ao-clicar.md) | Comparação de itens do PNCP ao clicar | Aceita |
| [0026](0026-termos-de-uso-e-privacidade-com-aceite.md) | Termos de Uso e Política de Privacidade com aceite por usuário | Aceita |
| [0027](0027-liberar-modulos-por-empresa.md) | Liberar módulos por empresa pelo painel da plataforma | Aceita |
| [0028](0028-chamados-de-suporte.md) | Chamados de suporte dentro do sistema | Aceita |
| [0029](0029-login-em-duas-etapas.md) | Login em duas etapas, opcional por usuário | Aceita |
| [0030](0030-kanban-da-empresa.md) | Kanban da empresa como módulo adicional | Aceita |
| [0031](0031-dashboard-modular-personalizavel.md) | Dashboard modular e personalizável (proposta) | Proposta |

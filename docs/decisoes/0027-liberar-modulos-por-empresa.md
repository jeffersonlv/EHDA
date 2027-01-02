# ADR-0027: Liberar módulos por empresa pelo painel da plataforma

- **Status:** Aceita
- **Data:** 2027-01-02
- **Altera:** ADR-0017 ("todos os módulos existem em todos os planos") e amplia o ADR-0023 (ativação por empresa)

## Contexto

Jef pediu, em 02/01/2027, para liberar módulos adicionais a cada empresa conforme a necessidade, pelo painel do admin da plataforma. A ativação por empresa já existia (`company_module_activations`, `config/addons.php`), mas só "Licitações abertas" a usava.

## Decisão

1. Passam a ser liberáveis por empresa: **Orçamentos, Calculadora, Resultado e pós-venda e Documentações**, além de Licitações abertas. A lista foi proposta na implementação e muda só em `config/addons.php`.
2. Painel, editais, órgãos, fornecedores, produtos e margens são o núcleo e ficam sempre ligados.
3. Os quatro módulos já faziam parte do sistema (`default_on`): sem linha no banco valem como ativos. Empresas atuais não perdem nada e não há migration.
4. Empresa nova criada no painel começa só com os módulos marcados no formulário (nenhum vem marcado). O comando `ehda:create-company` mantém os padrões do catálogo.
5. Desligado, o módulo com `gates_permissions` sai da permissão efetiva (`PermissionResolver`) de todos os usuários da empresa, inclusive o Admin. Menu, rotas, painel, avisos, resumo por e-mail e MCP seguem essa mesma regra. Os dados e os perfis não são apagados e voltam ao religar.
6. Os quatro módulos não têm preço à parte. A cobrança continua manual.

## Alternativas consideradas

- **Checar o módulo em cada rota e tela:** descartada. São muitos pontos, e esquecer um deles abriria o acesso.
- **Gravar uma linha ativa para cada empresa atual por migration:** descartada. O `default_on` dá o mesmo resultado sem mexer no banco.
- **Ligar os módulos ao plano:** descartada. O pedido é liberar por empresa.

## Consequências

- Uma consulta a mais por requisição para ler a situação dos módulos.
- Desligar "Resultado e pós-venda" também tira o registro do resultado do edital, que usa a mesma permissão (ADR-0012).
- Testes: `tests/Feature/Admin/CompanyModulesTest.php` (padrão, bloqueio, religar, isolamento A × B, criação de empresa).

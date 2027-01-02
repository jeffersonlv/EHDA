# ADR-0030: Kanban da empresa como módulo adicional

- **Status:** Aceita
- **Data:** 2027-01-02

## Contexto

Jef pediu um Kanban próprio no EHDA, com base no que já existe no UaiLabs. Lá os quadros são divididos por loja, o que o EHDA não tem, e a tela usa Bootstrap e janelas em JavaScript.

## Decisão

- Cada empresa tem os seus quadros (ADR-0003). O Kanban é módulo adicional (`kanban` em `config/addons.php`), desligado por padrão e liberado pelo admin da plataforma.
- As rotas usam o middleware `addon:kanban`: módulo desligado responde 404. Com o módulo ligado, vale a matriz de permissões (ADR-0012): Ver, Criar, Editar e Excluir.
- Coluna, cartão e subtarefa são autorizados pelo quadro (`KanbanBoardPolicy`) e resolvidos dentro dele (`scopeBindings`).
- Quadro aberto é visto por todos com acesso ao Kanban. Quadro privado é visto por quem criou, pelos membros e pelos Admins da empresa; para os demais responde 404.
- Nome, descrição e privacidade só mudam por quem criou o quadro ou por um Admin da empresa.
- A conclusão vem da coluna (`is_done`): o cartão que entra nela fica concluído e, se sair, reabre. Não há um botão "concluir" separado.
- Ao mover, a tela informa o cartão vizinho (`before`), e não um número de posição, para a ordem ficar certa com a tela filtrada ou desatualizada.
- No toque e no teclado, a coluna é trocada dentro do cartão. Arrastar e soltar é só para mouse.

## Alternativas consideradas

- Copiar o Kanban do UaiLabs: a interface e a divisão por loja não servem ao EHDA.
- Biblioteca de arrastar e soltar: dependência nova para algo que o navegador já faz.
- Usar `audit_logs` como histórico do quadro: a auditoria é do Admin e não guarda a frase pronta; o histórico do quadro é para a equipe toda.

## Consequências

- Tabelas novas: `kanban_boards`, `kanban_board_members`, `kanban_columns`, `kanban_cards`, `kanban_card_assignees`, `kanban_subtasks` e `kanban_activities`.
- Os perfis Gestor e Operador das empresas que já existem ganham o módulo pela migration; perfis próprios são ajustados pelo Admin da empresa.
- Desligar o módulo esconde os quadros sem apagar nada.
- Fora desta versão: avisos de prazo por e-mail e ferramentas no MCP.

## Emenda (02/01/2027): cartão ligado a edital

- O cartão pode apontar para um edital da mesma empresa (`kanban_cards.tender_id`, opcional; apagar o edital só solta o cartão).
- Na tela do edital aparecem só os cartões de quadros que o usuário enxerga (`KanbanBoard::scopeVisibleTo`), e só com o módulo Kanban ligado e a permissão de Ver.
- O mesmo vale para órgão, produto e fornecedor (`public_body_id`, `product_id`, `supplier_id`). Cada cartão aponta para no máximo um de cada tipo.
- Um edital, órgão, produto ou fornecedor pode ter vários cartões. A lista aparece na tela de edição do órgão e do produto e na tela do fornecedor.

- O preço em `config/addons.php` repete o das Licitações abertas até o Jef definir o valor.

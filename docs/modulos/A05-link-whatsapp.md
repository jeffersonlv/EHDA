# A05 — Link para abrir conversa no WhatsApp

**Status:** só plano (Jef, 07/12/2026). Nada implementado; entra na fila quando ele aprovar.

## Pedido
Se o telefone cadastrado for WhatsApp, mostrar um link que abre a conversa no aplicativo.

## Desenho proposto
- **Onde:** telefones de contato de fornecedores (`supplier_contacts.phone`, hoje o único telefone do sistema) e, se vierem a existir, telefones de usuários e da empresa.
- **Como saber que é WhatsApp:** o sistema não consegue detectar. Novo campo **`phone_is_whatsapp`** (boolean, padrão falso) com a caixa "Este número é WhatsApp" ao lado do telefone. Contatos existentes ficam desmarcados.
- **Link:** `https://wa.me/<número só com dígitos, com DDI>`. Número brasileiro sem DDI recebe o prefixo `55`; o telefone continua guardado como digitado e o link é montado na exibição por uma função única (`WhatsAppLink`), com testes.
- **Segurança:** o link só nasce de dígitos normalizados (nada digitado entra na URL sem filtro); abre em nova aba com `rel="noopener noreferrer"`. Mensagem pré-preenchida fica fora desta fase.
- **Telefone inválido** (poucos dígitos, letras): sem link, sem erro; o telefone aparece normal.
- **Permissão e multi-tenant:** nenhuma regra nova; quem vê o contato vê o link.

## Testes previstos
1. Fixture de normalização (fixa, gerada pelo diretor): `(11) 91234-5678`, `+55 11 91234-5678`, `0055...`, número irlandês `+353 87 123 4567`, vazio, curto, com letras.
2. Caixa desmarcada: sem link. Marcada com número válido: link `wa.me` correto.
3. Marcada com número inválido: sem link e sem exceção.
4. O link tem `target="_blank"` e `rel` seguro.

## Estimativa
Pequena: cerca de US$ 1-2, uma migração, um helper, uma caixa no formulário e o link na tela.

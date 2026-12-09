# A05 — Link para abrir conversa no WhatsApp

**Status:** entregue, no main (registro do projeto, 09/12/2026). O escopo abaixo é o aprovado por Jef em 07/12/2026.

## Pedido
Se o telefone cadastrado for WhatsApp, mostrar um link que abre a conversa no aplicativo.

## Desenho proposto
- **Onde (Jef, 07/12: "pode ser todos"):** em todo telefone do sistema. Hoje só existe `supplier_contacts.phone`; telefone de usuário e da empresa ainda **não existem** e entram nesta fase como campos novos opcionais (`users.phone`, `companies.phone`), cada um com sua caixa "é WhatsApp". Qualquer telefone criado depois usa o mesmo componente.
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
Pequena: cerca de US$ 2-3 (três tabelas), migrações, um helper, uma caixa no formulário e o link na tela.

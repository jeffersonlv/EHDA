# A05 — Revisão (link do WhatsApp)

**Data:** 10/12/2026 · **Escopo entregue:** caixa "Este número é WhatsApp" nos telefones da empresa (`companies.phone_is_whatsapp`), do usuário (`users.phone_is_whatsapp`) e do celular do contato do fornecedor (`supplier_contacts.mobile_is_whatsapp`); link `wa.me` gerado por `App\Support\WhatsAppLink`. Commits: `0ca3e2f`, `7c3c958`, `a9a9f78`. Plano: `A05-link-whatsapp.md`.

## Como foi revisado

Revisão feita nesta sessão por leitura do código no `main`, sem agentes separados e sem rodar a suíte.

## Conferido

- **Geração do link** (`app/Support/WhatsAppLink.php`): sai só de dígitos. Letras, `+` fora do início ou mais de um `+` não geram link. Número brasileiro com DDD de 10 ou 11 dígitos recebe `55`, e o zero de tronco é removido antes. Sem DDI, o link só sai com 10 a 15 dígitos no total. Sem a caixa marcada, não há link.
- **Renderização** (`settings/company.blade.php`, `suppliers/_contact.blade.php`): o link entra em `href` pelo `{{ }}` do Blade, com escape. Abre em nova aba com `rel="noopener noreferrer"`.
- **Padrão:** as três colunas nascem com `default(false)`. Contatos já existentes ficam desmarcados.

## Achados

Nenhum achado nos trechos lidos.

Ainda não conferido nesta revisão: a tela de usuários (`settings/users/form.blade.php`) só foi vista até a caixa de marcação; o link dela não foi lido.

## Pendências conhecidas

- A mensagem pré-preenchida do WhatsApp ficou fora desta fase, como previsto no plano.

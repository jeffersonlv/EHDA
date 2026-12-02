# M7 — Identidade visual (verde do tom Palmeiras)

**Data:** 02/12/2026 · **Responsável:** diretor de TI (feito direto, sem agente: mudança de um arquivo de tokens) · **ADR:** 0011

## Escopo

- Troca da cor da marca (`brand`) do azul para o **verde no tom do Palmeiras**, só a cor, **sem escudo, nome ou marca do clube** (pedido do cliente, decisão de Jef).
- Fonte única: `resources/design/tokens.json` (objeto `brand`), lida pelo Tailwind e pelo `DesignTokens`. Nenhuma view mudou.
- Fora: protótipo/canvas em `design/` (continua azul, é referência histórica do UX); cores semânticas (sucesso, aviso, perigo) inalteradas.

## Escala

| Tom | Cor | Branco sobre |
|---|---|---|
| 50 | `#F0F6F3` | — |
| 100 | `#E0ECE7` | — |
| 200 | `#BFD8CD` | — |
| 300 | `#8CB9A5` | — |
| 400 | `#529677` | 3,51 (não usar com texto branco) |
| 500 | `#247A53` | 5,27 |
| **600 / DEFAULT** | **`#006437`** | 7,30 |
| 700 | `#00522D` | 9,35 |
| 800 | `#004224` | 11,64 |
| 900 | `#00341D` | 13,92 |
| 950 | `#002414` | 16,63 |

Clareados/escurecidos por mistura com branco/preto a partir do 600. Contraste AA (≥ 4,5:1) com texto branco conferido nos tons 500–950 por teste automático (`DesignTokensTest`).

## Verificação

1512 testes Pest e 131 Vitest; build; capturas do login e do painel em 1440 e 390 px (verde em links, navegação e destaques, sem regressão de layout). **Aceito.**

**Logo (02/12/2026):** o logo circular do EHDA enviado pelo cliente (azul-marinho e dourado) foi recortado (`design/brand/`) e substitui o quadrado com "E" na barra lateral, no menu do celular, no login e nas páginas de erro; também vira favicon e ícone do iPhone. A cor da marca (verde) continua nos botões e links.

**Observação:** o verde da marca é próximo do verde de "sucesso" (`#0D6340`), mas os dois aparecem em formas diferentes (links/botões × selos com fundo claro). Se o cliente achar confuso, ajustar só o objeto `success` do mesmo arquivo.

# Design

- `prototipo/EHDA-prototipo-navegavel.html` — abra no navegador (funciona offline). Índice das 21 telas, seletor Celular 390 / Tablet 768 / Desktop 1440, setas ← → para navegar. Estático: botões e formulários não salvam.
- `exports/EHDA-Responsividade.pdf` — apresentação para o cliente: capa, princípios de responsividade e uma prancha por tela com os três tamanhos lado a lado.
- `canvas/` — fontes das telas no formato do canvas de Design (`*.dc.html` + `canvas.json`). A cópia viva fica no canvas do claude.ai (link no README raiz); esta pasta é o snapshot de 27/11/2026.

## Regenerar

Requer Python 3, Node.js (avalia a lógica das telas) e, para o PDF, Playwright com Chromium e `pypdf`.

```bash
cd design/tools
python build_proto.py   # gera prototipo/EHDA-prototipo-navegavel.html
pip install playwright pypdf && playwright install chromium
python build_pdf.py     # gera exports/EHDA-Responsividade.pdf
```

Arquivos intermediários vão para `design/build/` (ignorado pelo Git). As fontes Inter e Space Grotesk precisam estar instaladas para o PDF sair igual.

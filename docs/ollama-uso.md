# Uso do agente local (Ollama)

Registro de cada delegação ao `qwen2.5-coder:7b` (regra em `CLAUDE.md`). Serve para medir se a delegação compensa.

| Data | Id | Tarefa | Tempo de resposta | Resultado (como veio / ajustado / descartado) | Observação |
|---|---|---|---|---|---|
| 2026-12-02 | ehda-m2-decimal-qty-01 | Classe pura `DecimalQuantity` (milésimos sem float) + testes Pest unitários — item REV2-03 do M2 | 6 s | **Descartado (erro)**: `<!-- ERROR --> (404) Not Found` do Ollama | Provável causa: modelo `qwen2.5-coder:7b` não baixado no servidor (`ollama pull qwen2.5-coder:7b`); o script em execução não gerou `models.txt`. Tarefa feita pelo diretor; 79 testes verdes. |

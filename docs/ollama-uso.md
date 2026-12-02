# Uso do agente local (Ollama)

Registro de cada delegação ao `qwen2.5-coder:7b` (regra em `CLAUDE.md`). Serve para medir se a delegação compensa.

| Data | Id | Tarefa | Tempo de resposta | Resultado (como veio / ajustado / descartado) | Observação |
|---|---|---|---|---|---|
| 2026-12-02 | ehda-m2-decimal-qty-01 | Classe pura `DecimalQuantity` (milésimos sem float) + testes Pest unitários — item REV2-03 do M2 | 6 s | **Descartado (erro)**: `<!-- ERROR --> (404) Not Found` do Ollama | Provável causa: modelo `qwen2.5-coder:7b` não baixado no servidor (`ollama pull qwen2.5-coder:7b`); o script em execução não gerou `models.txt`. Tarefa feita pelo diretor; 79 testes verdes. |
| 2026-12-02 | ehda-ping-02 | Teste de funcionamento (função `slugify`) | 6 s | **Erro**: `(404) Not Found`, corpo vazio | O modelo `qwen2.5-coder:7b` aparece em `models.txt` (`/api/tags` responde), mas `/api/chat` devolve 404. Suspeita: versão antiga do Ollama sem `/api/chat`, ou outro serviço na porta 11434. Aguardando diagnóstico do Jef. |
| 2026-12-02 | ehda-ping-03 | Teste de funcionamento (função `slugify`) | 21 s (18,1 s no modelo, 70 tokens) | **Funcionou; qualidade insuficiente** (seria ajustado) | Ignorou o requisito de remover acentos: "ação" viraria "a-o". Confirma a regra de revisar sempre a saída. |

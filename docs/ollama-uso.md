# Uso do agente local (Ollama)

Registro de cada delegação ao `qwen2.5-coder:7b` (regra em `CLAUDE.md`). Serve para medir se a delegação compensa.

| Data | Id | Tarefa | Tempo de resposta | Resultado (como veio / ajustado / descartado) | Observação |
|---|---|---|---|---|---|
| 2026-12-02 | ehda-m2-decimal-qty-01 | Classe pura `DecimalQuantity` (milésimos sem float) + testes Pest unitários — item REV2-03 do M2 | 6 s | **Descartado (erro)**: `<!-- ERROR --> (404) Not Found` do Ollama | Provável causa: modelo `qwen2.5-coder:7b` não baixado no servidor (`ollama pull qwen2.5-coder:7b`); o script em execução não gerou `models.txt`. Tarefa feita pelo diretor; 79 testes verdes. |
| 2026-12-02 | ehda-ping-02 | Teste de funcionamento (função `slugify`) | 6 s | **Erro**: `(404) Not Found`, corpo vazio | O modelo `qwen2.5-coder:7b` aparece em `models.txt` (`/api/tags` responde), mas `/api/chat` devolve 404. Suspeita: versão antiga do Ollama sem `/api/chat`, ou outro serviço na porta 11434. Aguardando diagnóstico do Jef. |
| 2026-12-02 | ehda-ping-03 | Teste de funcionamento (função `slugify`) | 21 s (18,1 s no modelo, 70 tokens) | **Funcionou; qualidade insuficiente** (seria ajustado) | Ignorou o requisito de remover acentos: "ação" viraria "a-o". Confirma a regra de revisar sempre a saída. |
| 2026-12-02 | ehda-m4-migration-sim-01 | Migration `price_simulations` (PT) | 81 s (471 tokens) | **Ajustado** (só o docblock mudou de lugar) | Todas as colunas, FKs e índices corretos. |
| 2026-12-02 | ehda-m4-migration-ref-02 | Migration `tender_items.reference_price` (PT) | 23 s (154 tokens) | **Ajustado** (tipos `void`, docblock) | Lógica correta. |
| 2026-12-02 | ehda-m4-pest-fixture-03 | Teste Pest dirigido pelo fixture (PT) | 84 s (483 tokens) | **Descartado** | Escreveu PHPUnit em vez de Pest, trait inexistente, calcula antes de checar erro. Reescrito pelo diretor. |
| 2026-12-02 | ehda-m4-vitest-fixture-06 | Teste Vitest dirigido pelo fixture (**EN**) | 45 s (283 tokens) | **Ajustado** | Estrutura e mapeamento certos; corrigidos entrada camelCase, captura do erro e veredito. |
| 2026-12-02 | ehda-m4-lang-07 | `lang/pt_BR/price_simulations.php` (**EN**, textos em PT) | 186 s (1059 tokens) | **Ajustado** | Copiou as chaves do exemplo, chave duplicada, ponto removido, nomes de chave ruins. |
| 2026-12-02 | ehda-m5-migrations-08 | Migrations `commitment_notes` e `commitment_note_items` (**EN**, com molde) | 95 s (519 tokens) | **Ajustado** (só docblocks) | Colunas, FKs, unique e índices exatos na primeira tentativa. |
| 2026-12-02 | ehda-m5-factories-09 | Factories `CommitmentNote` e `CommitmentNoteItem` (**EN**, com molde) | 91 s (491 tokens) | **Ajustado** | "Nota de compromisso" → "empenho", import sobrando; item criado passou a ser **vencido** (regra que o pedido não dizia). |
| 2026-12-02 | ehda-m5b-purchases-10 | Migration `purchases` (**EN**, com molde) | 253 s (365 tokens) | **Ajustado** | Colunas e índices certos, mas `->unique()` depois de `constrained()` é ignorado em silêncio (a regra 1 compra por item não seria criada). Pego na revisão do diretor. |
| 2026-12-02 | ehda-m6a-received-11 | Migration `purchases.received_at/received_by` (**EN**, com molde) | 134 s (183 tokens) | **Ajustado** | Correta; só `->after()` depois de `constrained()` (ignorado). Mesmo padrão do pedido 10: incluir essa regra nos próximos pedidos. |
| 2026-12-02 | ehda-m6b-userflags-12 | Migration `users` (flags de senha) (**EN**, com molde + regra do `after()`) | 145 s (207 tokens) | **Usado como veio** | Primeira saída sem nenhum ajuste: a regra explícita sobre `after()`/`constrained()` resolveu o erro dos pedidos 10 e 11. |

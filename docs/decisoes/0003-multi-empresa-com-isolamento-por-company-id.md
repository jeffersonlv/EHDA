# ADR-0003: Multi-empresa com isolamento por `company_id` (padrão Photo Party)

- **Status:** Aceita
- **Data:** 2026-11-27

## Contexto

O EHDA atende várias empresas. Editais, fornecedores, orçamentos, documentos e margens de uma empresa nunca podem aparecer, ser listados, baixados ou adivinhados por outra. O Photo Party já resolve isso com um padrão testado.

## Decisão

Banco único com esquema compartilhado, seguindo o padrão `BelongsToAccount` do Photo Party, aqui chamado `BelongsToCompany`:

1. Toda tabela de negócio tem `company_id` e o model usa a trait `BelongsToCompany` (escopo global por empresa do usuário autenticado; nega por padrão).
2. `company_id` **nunca** vem do request: sempre do usuário autenticado. Não é mass-assignable.
3. Toda rota de recurso tem policy. Recurso de outra empresa responde **404**, não 403.
4. Chaves públicas em URL são UUID v4 (`Str::uuid()`), nunca ID sequencial.
5. Arquivos (PDFs de orçamento, documentos) ficam em `storage/app/private/companies/{company_uuid}/...`, nunca em `public/`, e só saem por rota com policy ou URL assinada com expiração.
6. Toda funcionalidade nova tem **teste de isolamento**: empresa A tenta acessar recurso da empresa B → 404.

## Alternativas consideradas

- Um banco por empresa: isolamento máximo, operação cara e incompatível com hospedagem compartilhada.
- Esquema por empresa: complexo no Laravel, sem ganho para o volume esperado.

## Consequências

- Seeds de demonstração sempre com duas empresas (A e B).
- Jobs agendados (sem usuário autenticado) filtram por empresa explicitamente.
- O agente de segurança bloqueia qualquer entrega sem teste de isolamento.

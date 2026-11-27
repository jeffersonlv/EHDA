# ADR-0002: Stack igual à do Photo Party (Laravel 13 + Blade/Alpine)

- **Status:** Aceita
- **Data:** 2026-11-27
- **Substitui:** a proposta anterior deste ADR (Laravel + React)

## Contexto

A equipe já tem um produto em produção, o Photo Party (`jeffersonlv/photoparty`), com stack, segurança, testes, CI e deploy resolvidos para o Hostinger. Reaproveitar o mesmo padrão reduz risco, custo e tempo, e deixa os dois projetos com a mesma manutenção. Jef aprovou usar "as tecnologias do photoparty" em 27/11/2026.

## Decisão

- **Back-end:** PHP 8.3 + Laravel 13 (composer `config.platform.php` = 8.3), monolito.
- **Banco:** MySQL (SQLite em memória nos testes).
- **Front-end:** Blade + Alpine.js (`@alpinejs/csp`) + Tailwind CSS 3, build com Vite **feito no CI** (GitHub Actions compila `public/build` e commita no `main`); o servidor não tem Node.
- **Testes:** Pest 4 (PHP) e Vitest (JS, quando houver lógica no front).
- **Qualidade:** Laravel Pint, `composer audit` e `npm audit`.
- **Fila e agendamento:** driver `database`, processado pelo cron (`schedule:run` a cada minuto).
- **Idioma:** código em inglês (classes, tabelas, rotas); interface e comentários de negócio em português do Brasil, via arquivos de tradução do Laravel.

## Alternativas consideradas

- Laravel + React (proposta anterior): exige Node/SPA, mais peças e mais superfície de ataque, sem ganho real para um sistema administrativo de formulários e listas.
- Livewire/Inertia: fora do padrão já validado no Photo Party.

## Consequências

- As telas do protótipo (`design/`) viram views Blade + Tailwind. O HTML/CSS do protótipo é a referência visual.
- Interatividade (drawer, modal, calculadora, abas) em Alpine.js.
- Antes de adicionar qualquer pacote Composer/npm, pedir aprovação.

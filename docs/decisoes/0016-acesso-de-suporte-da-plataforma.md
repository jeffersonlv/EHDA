# ADR-0016: Manutenção e acesso de suporte pelo admin da plataforma

- **Status:** Aceita
- **Data:** 2026-12-02
- **Amplia:** ADR-0012 (perfis e permissões) e ADR-0003 (isolamento por empresa)

## Contexto

Pelo ADR-0012, só o Admin da empresa gerencia usuários, perfis e ajustes; o admin da plataforma (`is_platform_admin`, sem empresa) cria a empresa e o primeiro Admin, suspende/reativa e reemite a senha provisória de Admins (M6b). Jef, dono do SaaS, precisa **criar e fazer manutenção** em qualquer empresa e **acessar para verificar** problemas relatados pelos clientes.

## Decisão

1. **Manutenção pelo /admin:** na página da empresa (`/admin/companies/{company}`), abas **Usuários**, **Perfis** e **Ajustes individuais** com as mesmas ações do Admin da empresa (M6b), reaproveitando os mesmos serviços e regras (último Admin protegido, senha provisória mostrada uma vez, `no-store`, sessões derrubadas, `lockForUpdate`). A empresa é sempre a da URL (nunca do corpo da requisição).
2. **"Acessar como" (impersonação de suporte):** o admin da plataforma escolhe um usuário **ativo** de uma empresa **ativa** e passa a navegar como ele, sem conhecer a senha.
   - Faixa fixa em todas as páginas: "Acesso de suporte: você está como {nome} ({empresa}) — Sair do acesso".
   - Expira em **60 minutos**; ao expirar ou ao sair, volta para a sessão do admin da plataforma, na página da empresa.
   - **Bloqueado durante o acesso:** "Minha senha", redefinição de senha, criar/editar/desativar usuários e perfis, ajustes individuais e o próprio /admin (para manutenção, usar o item 1, auditado como plataforma). Não dá para encadear acessos nem acessar como outro admin da plataforma ou como usuário desativado/de empresa suspensa.
   - A sessão é regenerada ao entrar e ao sair; o `remember me` não é usado durante o acesso.
   - **Auditoria:** toda ação durante o acesso grava `meta.impersonated_by` (id do admin da plataforma); início e fim do acesso também são auditados (`support.impersonation.started/ended`), com IP.
3. **Auditoria da manutenção (item 1):** registros com `meta.via = "platform"` e o usuário real (admin da plataforma).

## Alternativas consideradas

- **Só leitura (visualizar sem agir):** mais restrito, mas não permite reproduzir o problema do cliente nem corrigir dados; Jef pediu manutenção.
- **Usar uma conta "suporte" dentro de cada empresa:** espalha credenciais compartilhadas e quebra a trilha de auditoria.
- **Acesso direto ao banco:** sem trilha de auditoria e arriscado.

## Consequências

- Novas rotas em `/admin/companies/{company}/…` e `/support/impersonation` (início/fim), middleware que aplica as restrições e a expiração, faixa no layout.
- Riscos: escalada de privilégio, sessão "presa" como outro usuário, ações sem trilha. Revisão de segurança adversarial obrigatória; testes para cada bloqueio, expiração, auditoria e isolamento.
- Transparência com o cliente: os registros de auditoria mostram quando o suporte agiu.

## Implementação

- **Contexto da empresa (manutenção):** o middleware `SetActingCompany` (alias `acting-company`, prioridade antes dos bindings) lê `{company}` da URL, exige admin da plataforma ativo (senão 404) e publica a empresa em `App\Support\ActingCompany` só durante a requisição. `BelongsToCompany`, `PermissionManager`, `UserService` e os Form Requests usam `ActingCompany::idFor()`: usuário de empresa continua na própria empresa; o admin da plataforma só age na da URL. `scopeBindings()` resolve `{user}`/`{role}` dentro dela (outra empresa → 404).
- **Rotas e telas:** `/admin/companies/{company}/users…` e `/roles…` (+ ajustes individuais por usuário, como no M6b) com controllers finos em `Admin\Company*Controller` sobre os mesmos serviços. As views de Configurações viraram compartilhadas (`SettingsRoutes` resolve as rotas de cada contexto; `x-layouts.settings`). Abas na página da empresa: Dados, Usuários, Perfis e permissões; os ajustes individuais ficam na linha do usuário. Auditoria com `meta.via = "platform"`.
- **Acesso de suporte:** `Services\Support\Impersonation` guarda `admin_id`, `user_id`, `company_id` e `started_at` só na sessão do servidor. Início `POST /support/impersonation/{company}/{user}`, fim `POST /support/impersonation/end` (CSRF; GET → 405); `login` sem remember e sessão regenerada nas duas pontas. Recusas: usuário inativo, empresa suspensa, admin da plataforma (fora da empresa → 404) e encadeamento.
- **Guarda:** `EnforceImpersonation` (prioridade antes de `SetActingCompany`, para 403 e não 404) aplica validade de 60 min e fim automático se o usuário acessado não puder mais entrar (volta à página da empresa); 403 em `password.*`, `settings.index/users/roles`, `admin.*` e novo início. `EnsurePasswordChanged` não age durante o acesso. Faixa "Acesso de suporte" em `layouts/base` e nas páginas de erro (não fixa no scroll, para não cobrir menu/barra móvel).
- **Auditoria:** `AuditLog::record` acrescenta `meta.impersonated_by` (da sessão, só quando o autor é o usuário acessado) e `meta.via`; `support.impersonation.started/ended` (motivo manual/expired/target_inactive) com IP, usuário = admin da plataforma.
- **Testes:** `tests/Feature/Admin/CompanyMaintenanceTest.php` e `tests/Feature/Support/ImpersonationTest.php`; testes de arquitetura/isolamento ajustados às novas rotas.

### Correções da revisão

- **REV9-01 (negar por padrão):** `EnforceImpersonation::ALLOWED` lista só os módulos de negócio (`dashboard`, `tenders.*`, `quotes.*`, `price-simulations.*`, `suppliers.*`, `public-bodies.*`, `products.*`, `segments.*`, `documents.*`, `home`), o fim do acesso e `logout`; todo o resto (`settings.*` inteiro, inclusive a empresa, `account.*`, `password.*`, `admin.*`, `support.*` exceto o fim, rotas sem nome) responde 403. O item "Configurações" some do menu durante o acesso. Teste de arquitetura percorre todas as rotas e falha se alguma não estiver classificada.
- **REV9-02:** sair durante o acesso grava `support.impersonation.ended` (motivo `logout`) e encerra a sessão toda, sem girar o `remember_token` do usuário acessado (`logoutCurrentDevice`).
- **REV9-03:** na expiração/fim automático, requisições JSON/XHR recebem 401 com `code` `support_expired`/`support_target_inactive`; navegação mantém o redirect.
- **REV9-04:** a exceção da varredura do M1 vale só para `admin.companies.roles.*`, e um teste falha se outra rota `admin.*` ligar a model de empresa.
- **REV9-05:** download/exportação durante o acesso grava `support.download` (sujeito + rota) com `impersonated_by`; leituras comuns seguem sem auditoria.
- **REV9-06:** `SetActingCompany` restaura o valor anterior no `finally` e o contexto é zerado no início de cada requisição. Ações de plataforma não devem usar streaming/`afterResponse` (o contexto já foi liberado).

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

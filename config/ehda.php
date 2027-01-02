<?php

use App\Enums\Module;

return [

    /*
    |--------------------------------------------------------------------------
    | Limites de tentativas (OWASP A07)
    |--------------------------------------------------------------------------
    |
    | login_attempts: tentativas erradas por e-mail + IP em 60 s antes do bloqueio.
    | O limite grosso por IP (20/min) fica no rate limiter "login" (AppServiceProvider).
    |
    */

    'rate_limits' => [
        'login_attempts' => (int) env('EHDA_LOGIN_ATTEMPTS', 5),

        // M1 (D11, QA1-02, SEC1-02): por usuário e por minuto, cada um com o seu contador.
        'exports_per_minute' => 10,
        'downloads_per_minute' => 60,
        'uploads_per_minute' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | "Manter conectado" (P5, SEC-02)
    |--------------------------------------------------------------------------
    |
    | Vale para o cookie (config/auth.php) e no servidor: token emitido há mais
    | que isto é recusado pelo middleware EnforceRememberLifetime.
    |
    */

    'remember_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Seeds de demonstração
    |--------------------------------------------------------------------------
    |
    | Senha dos usuários criados por `php artisan db:seed` (só local). Sem valor,
    | o seeder aborta. Produção usa ehda:create-admin e ehda:create-company.
    |
    */

    'seed_password' => env('SEED_PASSWORD'),

    // Homologação de demonstração (APP_ENV=staging): libera o DatabaseSeeder com SEED_PASSWORD forte.
    'demo_seed' => (bool) env('DEMO_SEED', false),

    /*
    |--------------------------------------------------------------------------
    | Fuso padrão das empresas
    |--------------------------------------------------------------------------
    |
    | O banco fica em UTC (APP_TIMEZONE); datas são exibidas no fuso da empresa
    | (companies.settings.timezone). Este é o valor de quem ainda não definiu (P6).
    |
    */

    'default_timezone' => 'America/Sao_Paulo',

    /*
    |--------------------------------------------------------------------------
    | Retenção de IP na auditoria (LGPD, P12)
    |--------------------------------------------------------------------------
    */

    'audit_ip_retention_days' => 90,

    /*
    |--------------------------------------------------------------------------
    | Chamados de suporte (ADR-0028)
    |--------------------------------------------------------------------------
    |
    | Quem recebe o aviso de chamado novo. Vazio: todos os admins ativos da plataforma.
    |
    */

    'support_email' => env('EHDA_SUPPORT_EMAIL'),

    /*
    |--------------------------------------------------------------------------
    | Documentações (M1, ADR-0006 e ADR-0013)
    |--------------------------------------------------------------------------
    |
    | document_alert_days: padrão de quem ainda não definiu
    | companies.settings.document_alert_days (tela no M6).
    | documents.max_kb: limite por PDF (P7: 10 MB). Conferir upload_max_filesize
    | e post_max_size ≥ 12M no Hostinger. A cota por empresa vem do plano (config/plans.php, A04a).
    |
    */

    'document_alert_days' => 30,

    'documents' => [
        'max_kb' => 10240,

        // A03b: tamanho máximo do XML da NF (KB); o PDF usa max_kb.
        'xml_max_kb' => 2048,
    ],

    /*
    |--------------------------------------------------------------------------
    | Resumo diário por e-mail (A03b)
    |--------------------------------------------------------------------------
    |
    | hour: hora LOCAL de cada empresa (fuso da empresa) em que o resumo é enfileirado; se o cron falhar nessa hora,
    | ainda vale nas 3 horas seguintes do mesmo dia. Com MAIL_MAILER=log nada é enviado.
    |
    */

    'digest' => [
        'hour' => (int) env('EHDA_DIGEST_HOUR', 8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Navegação da área da empresa (ordem do protótipo)
    |--------------------------------------------------------------------------
    |
    | Um item só aparece quando a rota existe (Route::has) — cada módulo "acende"
    | o seu item ao registrar a rota — e, se tiver "module", quando o usuário tem
    | "Ver" nesse módulo (ADR-0012). "admin_only": só perfil Admin do sistema.
    | "bottom": também na navegação inferior (celular/tablet).
    |
    */

    'navigation' => [
        ['route' => 'dashboard', 'label' => 'app.nav.dashboard', 'short' => 'app.nav.dashboard_short', 'icon' => 'dashboard', 'bottom' => true, 'module' => null],
        ['route' => 'widgets.index', 'label' => 'widgets.nav', 'icon' => 'dashboard', 'bottom' => false, 'module' => null],
        ['route' => 'tenders.index', 'label' => 'app.nav.tenders', 'icon' => 'tenders', 'bottom' => true, 'module' => Module::Tenders, 'badge' => 'tenders.pending'],
        ['route' => 'public-bodies.index', 'label' => 'app.nav.public_bodies', 'icon' => 'public_bodies', 'bottom' => false, 'module' => Module::PublicBodies],
        ['route' => 'suppliers.index', 'label' => 'app.nav.suppliers', 'icon' => 'suppliers', 'bottom' => false, 'module' => Module::Suppliers],
        ['route' => 'products.index', 'label' => 'app.nav.products', 'icon' => 'products', 'bottom' => false, 'module' => Module::Products],
        ['route' => 'quotes.index', 'label' => 'app.nav.quotes', 'icon' => 'quotes', 'bottom' => true, 'module' => Module::Quotes, 'badge' => 'quotes.awaiting'],
        ['route' => 'price-simulations.index', 'label' => 'app.nav.calculator', 'icon' => 'calculator', 'bottom' => false, 'module' => Module::Calculator],
        ['route' => 'documents.index', 'label' => 'app.nav.documents', 'short' => 'app.nav.documents_short', 'icon' => 'documents', 'bottom' => true, 'module' => Module::Documents, 'badge' => 'documents.alerts'],
        ['route' => 'public-notices.index', 'label' => 'public_notices.nav.title', 'icon' => 'tenders', 'bottom' => false, 'module' => Module::PublicNotices, 'addon' => 'public_notices'],
        ['route' => 'kanban.index', 'label' => 'kanban.title', 'icon' => 'kanban', 'bottom' => false, 'module' => Module::Kanban, 'addon' => 'kanban'],
        ['route' => 'settings.index', 'label' => 'app.nav.settings', 'icon' => 'settings', 'bottom' => false, 'module' => null, 'admin_only' => true, 'separated' => true],
        // ADR-0028: todo usuário da empresa; some durante o "Acessar como".
        ['route' => 'support-tickets.index', 'label' => 'support_tickets.nav', 'icon' => 'support', 'bottom' => false, 'module' => null, 'badge' => 'support.unread', 'hidden_in_support' => true],
    ],

    /*
    |--------------------------------------------------------------------------
    | Navegação da área da plataforma (/admin)
    |--------------------------------------------------------------------------
    */

    'admin_navigation' => [
        ['route' => 'admin.dashboard', 'label' => 'admin.nav.companies', 'icon' => 'companies', 'bottom' => true, 'module' => null],
        ['route' => 'admin.support-tickets.index', 'label' => 'support_tickets.nav', 'icon' => 'support', 'bottom' => true, 'module' => null, 'badge' => 'support.open'],
        ['route' => 'admin.finance.index', 'label' => 'finance.nav.title', 'icon' => 'finance', 'bottom' => true, 'module' => null],
        ['route' => 'admin.plans.index', 'label' => 'plans.limits.nav', 'icon' => 'settings', 'bottom' => true, 'module' => null],
        ['route' => 'admin.pncp.index', 'label' => 'public_notices.admin_status.title', 'icon' => 'tenders', 'bottom' => false, 'module' => null],
    ],

    /*
    |--------------------------------------------------------------------------
    | Avisos de sessão por Web Push (ADR-0021)
    |--------------------------------------------------------------------------
    |
    | lead_hours: quantas horas antes da sessão o aviso sai. As chaves VAPID ficam em config/webpush.php.
    |
    */

    'push' => [
        'lead_hours' => (int) env('EHDA_PUSH_LEAD_HOURS', 2),
    ],

];

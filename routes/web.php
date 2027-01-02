<?php

use App\Http\Controllers\Account\AlertPreferencesController;
use App\Http\Controllers\Account\DigestUnsubscribeController;
use App\Http\Controllers\Account\PasswordController;
use App\Http\Controllers\Account\PushSubscriptionController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\CustomDashboardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Legal\LegalAcceptanceController;
use App\Http\Controllers\Legal\LegalDocumentController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\Oauth\OauthAuthorizeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

/*
|--------------------------------------------------------------------------
| Autenticação (sem autocadastro: usuários nascem por comando, seed ou convite no M6)
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    // Segunda etapa do login (ADR-0029): a senha já conferiu, mas ninguém está logado ainda.
    Route::get('/login/code', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/login/code', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:login')->name('two-factor.challenge.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:password-reset')
        ->name('password.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Termos de Uso e Política de Privacidade (ADR-0026): textos públicos; o aceite é do usuário de empresa.
Route::get('/termos-de-uso', [LegalDocumentController::class, 'terms'])->name('legal.terms');
Route::get('/politica-de-privacidade', [LegalDocumentController::class, 'privacy'])->name('legal.privacy');
Route::middleware(['auth', 'company'])->group(function () {
    Route::get('/aceite', [LegalAcceptanceController::class, 'create'])->name('legal.accept');
    Route::post('/aceite', [LegalAcceptanceController::class, 'store'])->name('legal.accept.store');
});

// Minha senha (M6b): qualquer usuário logado, inclusive o admin da plataforma; fora do grupo "company".
Route::middleware('auth')->prefix('account')->group(function () {
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:password-change')->name('password.change.update');
});

// Login em duas etapas (ADR-0029): opcional, qualquer usuário logado, inclusive o admin da plataforma.
Route::middleware('auth')->prefix('account/two-factor')->name('account.two-factor.')->group(function () {
    Route::get('/', [TwoFactorController::class, 'show'])->name('show');

    Route::middleware('throttle:two-factor')->group(function () {
        Route::post('/', [TwoFactorController::class, 'store'])->name('store');
        Route::post('/confirm', [TwoFactorController::class, 'confirm'])->name('confirm');
        Route::post('/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('recovery-codes');
        Route::delete('/', [TwoFactorController::class, 'destroy'])->name('destroy');
    });
});

// Alertas por e-mail (A03b): preferência do próprio usuário de empresa (admin da plataforma => 404).
Route::middleware(['auth', 'company'])->prefix('account')->group(function () {
    Route::get('/alerts', [AlertPreferencesController::class, 'edit'])->name('account.alerts.edit');
    Route::put('/alerts', [AlertPreferencesController::class, 'update'])->name('account.alerts.update');

    // ADR-0021: inscrição de Web Push do próprio navegador. O usuário vem da sessão; o endpoint é só do usuário logado.
    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:30,1')->name('account.push.store');
    Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:30,1')->name('account.push.destroy');
    Route::post('/push-subscriptions/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:10,1')->name('account.push.test');
});

// Cancelar o resumo diário pelo link do e-mail: URL assinada, sem login, só desliga o resumo do usuário do link.
// REV12-03: em duas etapas. O GET assinado (validade de 30 dias) só mostra a confirmação, para que filtros de e-mail que abrem
// links não descadastrem ninguém; o POST (botão da página ou "one-click" dos clientes de e-mail, RFC 8058) é quem desliga.
Route::middleware(['signed', 'throttle:digest-unsubscribe'])->group(function () {
    Route::get('/digest/unsubscribe/{user}', [DigestUnsubscribeController::class, 'show'])->name('digest.unsubscribe');
    Route::post('/digest/unsubscribe/{user}', [DigestUnsubscribeController::class, 'store'])->name('digest.unsubscribe.confirm');
});

/*
|--------------------------------------------------------------------------
| Área da empresa
|--------------------------------------------------------------------------
|
| auth + usuário de empresa (admin da plataforma => 404). Recursos por {uuid},
| resolvidos com o escopo global da empresa (outra empresa => 404) e policy
| (sem permissão do módulo => 403, ADR-0012). scopeBindings() garante que
| recursos aninhados pertençam ao pai.
|
*/

Route::middleware(['auth', 'company'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Dashboard modular do usuário (ADR-0031): um layout por pessoa, com widgets do catálogo.
    Route::prefix('meu-painel')->name('widgets.')->group(function () {
        Route::get('/', [CustomDashboardController::class, 'index'])->name('index');
        Route::post('/widgets', [CustomDashboardController::class, 'store'])->name('store');
        Route::patch('/widgets/{widget}', [CustomDashboardController::class, 'update'])->where('widget', '[a-z_]+')->name('update');
        Route::delete('/widgets/{widget}', [CustomDashboardController::class, 'destroy'])->where('widget', '[a-z_]+')->name('destroy');
        Route::get('/widgets/{widget}/csv', [CustomDashboardController::class, 'export'])->where('widget', '[a-z_]+')->name('export');
        Route::post('/ordem', [CustomDashboardController::class, 'reorder'])->name('reorder');
        Route::post('/modelo', [CustomDashboardController::class, 'template'])->name('template');
        Route::post('/padrao', [CustomDashboardController::class, 'resetDefault'])->name('reset');
        Route::post('/versoes/{version}', [CustomDashboardController::class, 'restore'])->where('version', '[0-9a-fA-F-]{36}')->name('restore');
    });
    Route::get('/busca', GlobalSearchController::class)->name('search.index');
    Route::get('/avisos', NotificationsController::class)->name('notifications.index');
    Route::post('/avisos/lidos', [NotificationsController::class, 'mark'])->name('notifications.mark');

    // Próximos módulos (um arquivo de rotas por módulo, carregado em bootstrap/app.php):
    // Route::scopeBindings()->group(function () {
    //     Route::get('/tenders', ...)->middleware('can:tenders.view')->name('tenders.index');   // M2
    //     Route::get('/tenders/{tender}', ...)->name('tenders.show');                            // policy: TenderPolicy@view
    // });
});

/*
|--------------------------------------------------------------------------
| Consentimento do OAuth do MCP (A07): só o Admin da empresa, com login.
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'company', 'can:manage-company'])->group(function () {
    Route::get('/oauth/authorize', [OauthAuthorizeController::class, 'show'])->name('oauth.authorize');
    Route::post('/oauth/authorize', [OauthAuthorizeController::class, 'approve'])->name('oauth.authorize.approve');
});

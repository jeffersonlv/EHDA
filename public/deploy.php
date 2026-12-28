<?php

use Dotenv\Dotenv;

/**
 * deploy.php — EHDA deployment helper (adaptado do deploy.php do UaiLabs)
 * Protegido por token. Acesso: /deploy.php?token=SEU_TOKEN (DEPLOY_TOKEN no .env do servidor)
 *
 * Parâmetros opcionais (combináveis):
 *   &pull      → git fetch + reset --hard origin/main
 *   &composer  → composer install --no-dev (vendor não vai no git)
 *   &migrate   → php artisan migrate --force
 *   &clear     → php artisan optimize:clear
 *   &optimize  → php artisan optimize
 *   &all       → pull + composer + migrate + clear + optimize (deploy completo)
 *   &reseed    → SÓ homologação (APP_ENV=staging + DEMO_SEED=true): apaga o banco e recarrega a demonstração
 *
 * Pré-requisito: a pasta da aplicação é um clone do git (deploy/git-bootstrap.sh, uma vez via SSH).
 */

require dirname(__DIR__).'/vendor/autoload.php';
$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$secret = $_ENV['DEPLOY_TOKEN'] ?? getenv('DEPLOY_TOKEN');
if (! $secret || strlen($secret) < 32) {
    http_response_code(500);
    exit('DEPLOY_TOKEN ausente ou curto (mínimo 32 caracteres) no .env');
}

define('BASE', dirname(__DIR__));
define('PHP_BIN', '/opt/alt/php83/usr/bin/php');
define('ARTISAN', PHP_BIN.' '.BASE.'/artisan');
define('COMPOSER', $_ENV['DEPLOY_COMPOSER'] ?? '/usr/local/bin/composer');
// O deploy roda sem HOME definido (PHP via web): o Composer recusa sem HOME ou COMPOSER_HOME.
define('DEPLOY_HOME', $_ENV['DEPLOY_HOME'] ?? '/home/u671917614');

// ── Auth ─────────────────────────────────────────────────────────────────────
if (! hash_equals($secret, (string) ($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit('Forbidden');
}
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
@set_time_limit(300);

// ── Helpers ───────────────────────────────────────────────────────────────────
function run(string $cmd): array
{
    $output = [];
    $code = 0;
    exec($cmd.' 2>&1', $output, $code);

    return ['cmd' => $cmd, 'output' => implode("\n", $output), 'code' => $code];
}

function artisan(string $args): array
{
    return run(ARTISAN.' '.$args);
}

// ── Resolve which commands to run ─────────────────────────────────────────────
$jobs = [];

if (isset($_GET['all'])) {
    $_GET['pull'] = 1;
    $_GET['composer'] = 1;
    $_GET['migrate'] = 1;
    $_GET['clear'] = 1;
    $_GET['optimize'] = 1;
}

$isDemoStaging = ($_ENV['APP_ENV'] ?? '') === 'staging' && ($_ENV['DEMO_SEED'] ?? '') === 'true';

if (isset($_GET['pull'])) {
    $jobs[] = ['label' => 'git pull',          'result' => run('cd '.BASE.' && git fetch origin main && git reset --hard origin/main')];
}
if (isset($_GET['composer'])) {
    $jobs[] = ['label' => 'composer install',  'result' => run('cd '.BASE.' && HOME='.DEPLOY_HOME.' COMPOSER_HOME='.DEPLOY_HOME.'/.config/composer '.PHP_BIN.' '.COMPOSER.' install --no-dev --optimize-autoloader --no-interaction --no-progress')];
}
if (isset($_GET['migrate'])) {
    $jobs[] = ['label' => 'migrate --force',   'result' => artisan('migrate --force')];
    $jobs[] = ['label' => 'migrate pncp --force', 'result' => artisan('migrate --database=pncp --path=database/migrations/pncp --force')];
}
if (isset($_GET['reseed'])) {
    $jobs[] = $isDemoStaging
        ? ['label' => 'migrate:fresh --seed (demonstração)', 'result' => artisan('migrate:fresh --seed --force')]
        : ['label' => 'reseed', 'result' => ['cmd' => '', 'output' => 'Recusado: só em homologação de demonstração (APP_ENV=staging, DEMO_SEED=true).', 'code' => 1]];
}
if (isset($_GET['clear'])) {
    $jobs[] = ['label' => 'optimize:clear',    'result' => artisan('optimize:clear')];
}
if (isset($_GET['optimize'])) {
    $jobs[] = ['label' => 'optimize',          'result' => artisan('optimize')];
}

// ── Collect status info ───────────────────────────────────────────────────────
$gitLog = run('cd '.BASE.' && git log --oneline -5');
$gitStatus = run('cd '.BASE.' && git status --short');
$dbVersion = artisan("tinker --execute='echo DB::selectOne(\"select version() as v\")->v;'");
$laravelVer = '';
try {
    $composer = json_decode(file_get_contents(BASE.'/composer.json'), true);
    $laravelVer = $composer['require']['laravel/framework'] ?? '?';
} catch (Throwable) {
}

?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Deploy · EHDA</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{background:#0f172a;color:#e2e8f0;font-family:system-ui,sans-serif;font-size:14px;padding:1.5rem}
h1{font-size:1.3rem;font-weight:700;color:#34d399;margin-bottom:1.25rem}
h2{font-size:.85rem;font-weight:600;color:#94a3b8;text-transform:uppercase;letter-spacing:.07em;margin:.1rem 0 .6rem}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1.5rem}
@media(max-width:600px){.grid{grid-template-columns:1fr}}
.card{background:#1e293b;border-radius:10px;padding:1rem}
pre{background:#0f172a;border-radius:6px;padding:.75rem;font-size:.78rem;overflow-x:auto;white-space:pre-wrap;word-break:break-all;color:#94a3b8;margin-top:.4rem}
.badge{display:inline-block;padding:.15rem .5rem;border-radius:4px;font-size:.72rem;font-weight:700}
.badge-ok{background:rgba(52,211,153,.15);color:#34d399} .badge-fail{background:rgba(248,113,113,.15);color:#f87171}
.actions{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1.5rem}
.btn{display:inline-block;padding:.5rem 1rem;border-radius:8px;font-size:.82rem;font-weight:600;text-decoration:none}
.btn:hover{opacity:.85}
.btn-green{background:#006437;color:#fff} .btn-blue{background:#2563eb;color:#fff}
.btn-gray{background:#334155;color:#cbd5e1} .btn-yellow{background:#d97706;color:#fff} .btn-red{background:#dc2626;color:#fff}
.sep{color:#475569;align-self:center}
.result-block{margin-bottom:1rem}
.result-block h3{font-size:.82rem;font-weight:600;margin-bottom:.3rem}
.info-row{display:flex;gap:2rem;margin-bottom:1rem;flex-wrap:wrap}
.info-item{font-size:.8rem;color:#64748b}
.info-item span{color:#e2e8f0;font-weight:600}
</style>
</head>
<body>

<h1>Deploy · EHDA</h1>

<div class="info-row">
    <div class="info-item">PHP web <span><?= htmlspecialchars(PHP_VERSION) ?></span></div>
    <div class="info-item">PHP CLI <span><?= htmlspecialchars(trim(run(PHP_BIN.' -r "echo phpversion();"')['output']) ?: '?') ?></span></div>
    <div class="info-item">Laravel <span><?= htmlspecialchars($laravelVer) ?></span></div>
    <div class="info-item">Banco <span><?= htmlspecialchars(trim(strrchr("\n".$dbVersion['output'], "\n")) ?: '?') ?></span></div>
    <div class="info-item">Ambiente <span><?= htmlspecialchars($_ENV['APP_ENV'] ?? '?') ?></span></div>
    <div class="info-item">Data/hora <span><?= date('d/m/Y H:i:s') ?></span></div>
</div>

<?php $token = '?token='.rawurlencode($secret); ?>

<div class="actions">
    <a href="<?= $token ?>&all" class="btn btn-green">Deploy completo (pull + composer + migrate + optimize)</a>
    <span class="sep">|</span>
    <a href="<?= $token ?>&pull" class="btn btn-blue">git pull</a>
    <a href="<?= $token ?>&composer" class="btn btn-blue">composer</a>
    <a href="<?= $token ?>&migrate" class="btn btn-blue">migrate</a>
    <a href="<?= $token ?>&optimize" class="btn btn-blue">optimize</a>
    <span class="sep">|</span>
    <a href="<?= $token ?>&clear" class="btn btn-yellow">optimize:clear</a>
    <?php if ($isDemoStaging) { ?>
    <a href="<?= $token ?>&reseed&clear&optimize" class="btn btn-red" onclick="return confirm('Apagar TODO o banco da homologação e recarregar os dados de demonstração?')">Recarregar demonstração</a>
    <?php } ?>
    <span class="sep">|</span>
    <a href="<?= $token ?>" class="btn btn-gray">Só status</a>
</div>

<?php if ($jobs) { ?>
<div class="card" style="margin-bottom:1.5rem">
    <h2>Resultado</h2>
    <?php foreach ($jobs as $job) { ?>
    <div class="result-block">
        <h3>
            <span class="badge <?= $job['result']['code'] === 0 ? 'badge-ok' : 'badge-fail' ?>"><?= $job['result']['code'] === 0 ? '✓' : '✗' ?></span>
            &nbsp;<?= htmlspecialchars($job['label']) ?>
        </h3>
        <pre><?= htmlspecialchars($job['result']['output'] ?: '(sem output)') ?></pre>
    </div>
    <?php } ?>
</div>
<?php } ?>

<div class="grid">
    <div class="card"><h2>git log (últimos 5)</h2><pre><?= htmlspecialchars($gitLog['output'] ?: 'N/A') ?></pre></div>
    <div class="card"><h2>git status</h2><pre><?= htmlspecialchars($gitStatus['output'] ?: 'Limpo') ?></pre></div>
</div>

<?php $pending = artisan('migrate:status'); ?>
<div class="card"><h2>Status das migrations</h2><pre><?= htmlspecialchars($pending['output']) ?></pre></div>

</body>
</html>

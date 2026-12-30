<?php

use App\Support\AccessLogLine;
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
 *   &logs=errors → últimas linhas do log de erros (storage/logs/laravel*.log: 500, exceções…)
 *   &logs=access → log de acesso da aplicação, formato nginx (404, 500… de cada requisição);
 *                  &status=errors mostra só 4xx/5xx
 *
 * Pré-requisito: a pasta da aplicação é um clone do git (deploy/git-bootstrap.sh, uma vez via SSH).
 */

use App\Support\LogFiles;
use Dotenv\Dotenv;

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
if (isset($_GET['clear'])) {
    $jobs[] = ['label' => 'optimize:clear',    'result' => artisan('optimize:clear')];
}
if (isset($_GET['optimize'])) {
    $jobs[] = ['label' => 'optimize',          'result' => artisan('optimize')];
}

// ── Logs (&logs=errors | &logs=access) ───────────────────────────────────────
$logView = in_array($_GET['logs'] ?? '', ['errors', 'access'], true) ? $_GET['logs'] : null;
$onlyErrors = ($_GET['status'] ?? '') === 'errors';
$logLines = [];
$accessRows = [];
$accessCounts = ['total' => 0, '4xx' => 0, '5xx' => 0];

if ($logView === 'errors') {
    $logLines = LogFiles::newest(BASE.'/storage/logs', 'laravel*.log', 300);
}
if ($logView === 'access') {
    foreach (LogFiles::newest(BASE.'/storage/logs', 'access-*.log', 2000) as $line) {
        $row = AccessLogLine::parse($line);
        if ($row === null) {
            continue;
        }
        $accessCounts['total']++;
        if ($row['status'] >= 500) {
            $accessCounts['5xx']++;
        } elseif ($row['status'] >= 400) {
            $accessCounts['4xx']++;
        }
        if ($onlyErrors && $row['status'] < 400) {
            continue;
        }
        $accessRows[] = $row;
    }
    $accessRows = array_reverse(array_slice($accessRows, -200));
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
.log-wrap{overflow-x:auto;margin-top:.4rem}
.log-table{width:100%;border-collapse:collapse;font-size:.78rem}
.log-table th,.log-table td{text-align:left;padding:.35rem .5rem;border-bottom:1px solid #334155;vertical-align:top;white-space:nowrap}
.log-table td.path{white-space:normal;word-break:break-all}
.log-table th{color:#94a3b8;font-weight:600}
.st{font-weight:700}.st-2{color:#34d399}.st-3{color:#94a3b8}.st-4{color:#fbbf24}.st-5{color:#f87171}
.note{font-size:.78rem;color:#64748b;margin-bottom:.6rem}
.btn-line{background:transparent;border:1px solid #475569;color:#cbd5e1}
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
    <span class="sep">|</span>
    <a href="<?= $token ?>&logs=errors" class="btn btn-gray">Log de erros</a>
    <a href="<?= $token ?>&logs=access" class="btn btn-gray">Log de acesso</a>
    <span class="sep">|</span>
    <a href="<?= $token ?>" class="btn btn-gray">Só status</a>
</div>

<?php if ($logView === 'errors') { ?>
<div class="card" style="margin-bottom:1.5rem">
    <h2>Log de erros (laravel*.log)</h2>
    <p class="note">Últimas 300 linhas, da mais recente para a mais antiga no fim do arquivo. Erros 500 e exceções aparecem aqui; 404 aparecem no log de acesso.</p>
    <pre><?= htmlspecialchars($logLines ? implode("\n", $logLines) : 'Nenhum registro de erro.') ?></pre>
</div>
<?php } ?>

<?php if ($logView === 'access') { ?>
<div class="card" style="margin-bottom:1.5rem">
    <h2>Log de acesso (access-*.log)</h2>
    <p class="note">Últimas 2.000 requisições à aplicação (sem query string), mostrando até 200 linhas. Total: <?= $accessCounts['total'] ?> · 4xx: <?= $accessCounts['4xx'] ?> · 5xx: <?= $accessCounts['5xx'] ?>.</p>
    <div class="actions" style="margin-bottom:.8rem">
        <a href="<?= $token ?>&logs=access" class="btn btn-line">Todas</a>
        <a href="<?= $token ?>&logs=access&status=errors" class="btn btn-line">Só 4xx e 5xx</a>
    </div>
    <?php if ($accessRows) { ?>
    <div class="log-wrap">
        <table class="log-table">
            <thead><tr><th>Data/hora</th><th>Status</th><th>Método</th><th>Caminho</th><th>IP</th><th>Navegador</th></tr></thead>
            <tbody>
            <?php foreach ($accessRows as $row) { ?>
                <tr>
                    <td><?= htmlspecialchars($row['time']) ?></td>
                    <td><span class="st st-<?= intdiv($row['status'], 100) ?>"><?= $row['status'] ?></span></td>
                    <td><?= htmlspecialchars($row['method']) ?></td>
                    <td class="path"><?= htmlspecialchars(urldecode($row['path'])) ?></td>
                    <td><?= htmlspecialchars($row['ip']) ?></td>
                    <td class="path"><?= htmlspecialchars(mb_substr($row['userAgent'], 0, 60)) ?></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
    <?php } else { ?>
    <pre>Nenhuma requisição<?= $onlyErrors ? ' com erro' : '' ?> registrada ainda.</pre>
    <?php } ?>
</div>
<?php } ?>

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

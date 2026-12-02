<?php

// public/deploy.php roda fora do Laravel (exec + git): estas checagens evitam regressões de segurança.
it('protects deploy.php with a long token compared in constant time', function () {
    $source = file_get_contents(dirname(__DIR__, 3).'/public/deploy.php');

    expect($source)
        ->toContain('hash_equals($secret')
        ->toContain('strlen($secret) < 32')
        ->toContain("header('Cache-Control: no-store')")
        ->not->toMatch('/DEPLOY_TOKEN\s*=\s*[\'"][0-9a-f]{8,}/i');
});

it('only reseeds the demo staging database', function () {
    $source = file_get_contents(dirname(__DIR__, 3).'/public/deploy.php');

    expect($source)->toContain("\$isDemoStaging = (\$_ENV['APP_ENV'] ?? '') === 'staging' && (\$_ENV['DEMO_SEED'] ?? '') === 'true'");
});

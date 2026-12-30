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

it('has no button or action that wipes the database', function () {
    $source = file_get_contents(dirname(__DIR__, 3).'/public/deploy.php');

    expect($source)
        ->not->toContain('reseed')
        ->not->toContain('migrate:fresh')
        ->not->toContain('Recarregar demonstração');
});

it('offers the error and access log views, read only', function () {
    $source = file_get_contents(dirname(__DIR__, 3).'/public/deploy.php');

    expect($source)
        ->toContain('&logs=errors')
        ->toContain('&logs=access')
        ->toContain("LogFiles::newest(BASE.'/storage/logs', 'laravel*.log'")
        ->toContain("LogFiles::newest(BASE.'/storage/logs', 'access-*.log'")
        ->not->toContain('unlink(')
        ->not->toContain('file_put_contents(BASE');
});

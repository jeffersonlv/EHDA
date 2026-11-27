<?php

use App\Enums\CompanyStatus;
use App\Enums\Module;
use App\Enums\PermissionAction;
use Symfony\Component\Finder\Finder;

it('has every translation key used in views in pt_BR', function () {
    $keys = [];

    foreach (Finder::create()->files()->in([resource_path('views'), app_path()])->name('*.php') as $file) {
        preg_match_all("/(?:__|trans_choice|trans|@lang)\\(\\s*'([a-z_]+\\.[A-Za-z0-9_.]+)'/", $file->getContents(), $matches);

        foreach ($matches[1] as $key) {
            $keys[$key][] = $file->getRelativePathname();
        }
    }

    foreach (config('ehda.navigation') as $item) {
        $keys[$item['label']][] = 'config/ehda.php';
        if (isset($item['short'])) {
            $keys[$item['short']][] = 'config/ehda.php';
        }
    }

    expect(count($keys))->toBeGreaterThan(40);

    foreach ($keys as $key => $files) {
        // Chaves montadas dinamicamente (ex.: permissions.modules.{x}) terminam em ponto; ignoradas aqui.
        if (str_ends_with($key, '.')) {
            continue;
        }

        expect(trans()->hasForLocale($key, 'pt_BR'))->toBeTrue("{$key} (".implode(', ', array_unique($files)).')');
    }
});

it('has labels for every module, action and company status', function () {
    foreach (Module::cases() as $module) {
        expect(trans()->hasForLocale('permissions.modules.'.$module->value, 'pt_BR'))->toBeTrue($module->value);
    }

    foreach (PermissionAction::cases() as $action) {
        expect(trans()->hasForLocale('permissions.actions.'.$action->value, 'pt_BR'))->toBeTrue($action->value);
    }

    foreach (CompanyStatus::cases() as $status) {
        expect(trans()->hasForLocale('admin.status.'.$status->value, 'pt_BR'))->toBeTrue($status->value);
    }
});

it('runs in pt_BR with UTC in the database', function () {
    expect(app()->getLocale())->toBe('pt_BR')
        ->and(config('app.fallback_locale'))->toBe('pt_BR')
        ->and(config('app.timezone'))->toBe('UTC')
        ->and(__('auth.failed'))->toBe('E-mail ou senha incorretos.');
});

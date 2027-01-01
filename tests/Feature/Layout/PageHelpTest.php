<?php

use App\Models\Company;
use App\Models\Subscription;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;

it('has an about text and at least one can-do item for every help page used in views', function () {
    $keys = [];

    foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        preg_match_all('/help="([a-z_]+)"/', $file->getContents(), $matches);
        $keys = array_merge($keys, $matches[1]);
    }

    // Abas do detalhe do edital vêm do componente tenders/header (mapa $helpPage).
    $keys = array_merge($keys, ['tenders_show', 'tenders_documents', 'tenders_clarifications', 'post_sale_result', 'post_sale_note']);

    expect(count(array_unique($keys)))->toBeGreaterThan(40);

    foreach (array_unique($keys) as $key) {
        $help = trans('help.pages.'.$key);

        expect($help)->toBeArray("help.pages.{$key}")
            ->and($help['title'] ?? '')->not->toBe('')
            ->and($help['about'] ?? '')->not->toBe('')
            ->and($help['can_do'] ?? [])->not->toBeEmpty();
    }
});

it('shows the info button and dialog on a page, without prompts for plans without AI', function () {
    $html = $this->actingAs(companyAdminFor())->get('/dashboard')->getContent();

    expect($html)
        ->toContain('id="page-help-dashboard"')
        ->toContain('aria-haspopup="dialog"')
        ->toContain('x-data="pageHelp"')
        ->not->toContain('Dicas de prompt para a IA');
});

it('shows the prompt tips with copy buttons for companies on a plan with AI (MCP)', function () {
    $planWithAi = collect(config('plans.plans'))->filter(fn ($plan) => ($plan['mcp'] ?? false) === true)->keys()->first();
    expect($planWithAi)->not->toBeNull();

    $company = Company::factory()->create();
    (new Subscription)->forceFill([
        'company_id' => $company->getKey(),
        'plan' => $planWithAi,
        'status' => 'active',
        'source' => 'manual',
        'current_period_end' => now()->addMonth(),
    ])->save();

    $html = $this->actingAs(companyAdminFor($company))->get('/tenders')->getContent();

    expect($html)
        ->toContain('Dicas de prompt para a IA')
        ->toContain('x-data="promptCopy"')
        ->toContain('Copiar');
});

it('keeps the help view files free of fixed prompt-copy scripts (CSP build)', function () {
    $source = File::get(resource_path('views/components/page-help.blade.php'));

    expect($source)->not->toContain('<script')
        ->and($source)->not->toContain('onclick=');
});

it('shows the step-by-step help to every plan and the AI tips only with the AI plan', function () {
    $planWithAi = collect(config('plans.plans'))->filter(fn ($plan) => ($plan['mcp'] ?? false) === true)->keys()->first();
    $company = Company::factory()->create();
    (new Subscription)->forceFill([
        'company_id' => $company->getKey(),
        'plan' => $planWithAi,
        'status' => 'active',
        'source' => 'manual',
        'current_period_end' => now()->addMonth(),
    ])->save();

    $htmlWithoutAi = $this->actingAs(companyAdminFor())->get('/tenders')->getContent();
    expect($htmlWithoutAi)
        ->toContain('Passo a passo')
        ->not->toContain('Dicas para usar a IA melhor');

    $htmlWithAi = $this->actingAs(companyAdminFor($company))->get('/tenders')->getContent();
    expect($htmlWithAi)->toContain('Dicas para usar a IA melhor');
});

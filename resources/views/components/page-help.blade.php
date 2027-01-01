@props(['page', 'replace' => []])
{{--
    Ícone "i" ao lado do título da página: abre um modal com o que dá para fazer na tela.
    Para empresas com o plano de IA (MCP), o modal também traz dicas de prompt com botão "Copiar".
    O conteúdo vem de lang/pt_BR/help.php (help.pages.{page}).
--}}
@php
    $help = trans('help.pages.'.$page);
    $help = is_array($help) ? $help : null;
    $company = auth()->user()?->company;
    $aiPlan = $company ? app(\App\Services\Plans\PlanService::class)->aiEnabled($company) : false;
    // Trechos entre colchetes (ex.: "[nome do órgão]") trocados pelos valores de $replace, quando a tela tiver um.
    $prompts = $aiPlan ? array_map(fn (string $prompt) => strtr($prompt, $replace), $help['prompts'] ?? []) : [];
    $tips = $aiPlan ? ($help['tips'] ?? []) : [];
    $steps = $help['steps'] ?? [];
@endphp
@if ($help)
    <div x-data="pageHelp" x-on:keydown.escape.window="close" class="inline-flex shrink-0">
        <button type="button" x-ref="trigger" x-on:click="show" :aria-expanded="expanded" aria-haspopup="dialog" aria-controls="page-help-{{ $page }}" title="{{ __('help.button') }}" class="inline-flex h-11 w-11 items-center justify-center rounded-full border border-line bg-surface text-sm sm:h-7 sm:w-7 font-semibold italic text-brand-link hover:bg-surface-alt focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-link">
            <span aria-hidden="true">i</span>
            <span class="sr-only">{{ __('help.button') }}</span>
        </button>

        <div x-show="open" x-cloak id="page-help-{{ $page }}" class="fixed inset-0 z-50 flex items-center justify-center bg-scrim/40 p-4" x-on:click.self="close">
            <div role="dialog" aria-modal="true" aria-labelledby="page-help-{{ $page }}-title" class="card max-h-[85vh] w-full max-w-lg space-y-4 overflow-y-auto p-5 shadow-lg">
                <div class="flex items-start justify-between gap-4">
                    <h2 id="page-help-{{ $page }}-title" class="section-title">{{ $help['title'] }}</h2>
                    <button type="button" x-ref="close" x-on:click="close" class="btn btn-secondary shrink-0">{{ __('help.close') }}</button>
                </div>

                <p class="text-sm text-ink">{{ $help['about'] }}</p>

                <section class="space-y-2">
                    <h3 class="font-semibold text-ink">{{ __('help.can_do_title') }}</h3>
                    <ul class="list-disc space-y-1 pl-5 text-sm text-ink">
                        @foreach ($help['can_do'] as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                </section>

                @if ($steps)
                    <section class="space-y-2">
                        <h3 class="font-semibold text-ink">{{ __('help.steps_title') }}</h3>
                        <ol class="list-decimal space-y-1 pl-5 text-sm text-ink">
                            @foreach ($steps as $step)
                                <li>{{ $step }}</li>
                            @endforeach
                        </ol>
                    </section>
                @endif

                @if ($tips)
                    <section class="space-y-2">
                        <h3 class="font-semibold text-ink">{{ __('help.tips_title') }}</h3>
                        <ul class="list-disc space-y-1 pl-5 text-sm text-ink-muted">
                            @foreach ($tips as $tip)
                                <li>{{ $tip }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($prompts)
                    <section class="space-y-2">
                        <h3 class="font-semibold text-ink">{{ __('help.prompts_title') }}</h3>
                        <p class="text-sm text-ink-muted">{{ __('help.prompts_hint') }}</p>
                        <ul class="space-y-2">
                            @foreach ($prompts as $prompt)
                                <li x-data="promptCopy" data-copy="{{ __('help.copy') }}" data-copied="{{ __('help.copied') }}" class="flex flex-col gap-2 rounded-md border border-line bg-surface-alt p-3 sm:flex-row sm:items-start sm:justify-between">
                                    <p x-ref="text" class="text-sm text-ink">{{ $prompt }}</p>
                                    <button type="button" x-on:click="copy" class="btn btn-secondary shrink-0">
                                        <span x-text="label">{{ __('help.copy') }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </div>
    </div>
@endif

@php
    $shownToken = $credential['token'] ?? 'SEU_TOKEN';
    $url = $serverUrl;
    $claudeCode = 'claude mcp add --transport http ehda '.$url.' --header "Authorization: Bearer '.$shownToken.'"';
    $claudeDesktop = json_encode([
        'mcpServers' => [
            'ehda' => [
                'command' => 'npx',
                'args' => ['-y', 'mcp-remote', $url, '--header', 'Authorization: Bearer '.$shownToken],
            ],
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    $desktopHeader = "Nome: EHDA\nEndereço do servidor: {$url}\nAutenticação: Sem login (No sign-in)\nCabeçalho authorization: Bearer {$shownToken}";
    $other = "Endereço: {$url}\nTransporte: HTTP (Streamable HTTP)\nCabeçalho: Authorization: Bearer {$shownToken}";
@endphp
<x-layouts.app :title="__('mcp.screen.title')">
    <x-page-header help="settings_mcp" :title="__('mcp.screen.title')" :subtitle="__('mcp.screen.subtitle')" />

    <x-settings.tabs active="mcp" />

    @if ($test)
        <p class="{{ $test['ok'] ? 'card card-body text-sm' : 'alert alert-warn' }}" role="status">{{ $test['message'] }}</p>
    @endif

    @unless ($features->mcp())
        <p class="alert alert-warn" role="note">{{ __('mcp.screen.plan_locked') }}</p>
    @endunless

    @if ($credential)
        <section class="card" aria-labelledby="once-title">
            <div class="card-body flex flex-col gap-4">
                <h2 id="once-title" class="text-base font-semibold">{{ __('mcp.screen.once_title') }}</h2>
                <p class="alert alert-warn" role="note">{{ __('mcp.screen.once') }}</p>

                <div x-data="credentialCopy" data-copy="{{ __('mcp.screen.copy') }}" data-copied="{{ __('mcp.screen.copied') }}">
                    <div class="flex flex-wrap items-center gap-3">
                        <code x-ref="secret" class="select-all break-all rounded-md border border-line bg-surface-alt px-3 py-2 font-mono text-sm">{{ $credential['token'] }}</code>
                        <button type="button" x-on:click="copy" x-text="label" class="btn btn-secondary">{{ __('mcp.screen.copy') }}</button>
                    </div>
                    <p class="sr-only" role="status" x-text="status"></p>
                </div>

                <p class="text-sm text-ink-muted">{{ __('mcp.screen.expires', ['date' => \Illuminate\Support\Carbon::createFromTimestamp($credential['expires_at'], config('ehda.default_timezone'))->format(__('app.formats.date'))]) }}</p>

                <form method="POST" action="{{ route('settings.mcp.test') }}" class="flex flex-col gap-2">
                    @csrf
                    <input type="hidden" name="token" value="{{ $credential['token'] }}">
                    <p class="text-sm text-ink-muted">{{ __('mcp.screen.test_note') }}</p>
                    <div>
                        <button type="submit" class="btn btn-secondary">{{ __('mcp.screen.test') }}</button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    <section class="card" aria-labelledby="guide-title">
        <div class="card-body flex flex-col gap-4">
            <div>
                <h2 id="guide-title" class="text-base font-semibold">{{ __('mcp.screen.guide_title') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">{{ __('mcp.screen.guide_note') }}</p>
            </div>

            <p class="text-sm"><span class="field-label">{{ __('mcp.screen.server') }}</span> <span class="break-all">{{ $url }}</span></p>

            <details open class="rounded-md border border-line p-4" aria-labelledby="chatgpt-title">
                <summary id="chatgpt-title" class="cursor-pointer font-medium">{{ __('mcp.screen.chatgpt.title') }}</summary>
                <p class="mt-3 text-sm text-ink-muted">{{ __('mcp.screen.chatgpt.note') }}</p>
                <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm">
                    @foreach (__('mcp.screen.chatgpt.steps') as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
                <div class="mt-3" x-data="credentialCopy" data-copy="{{ __('mcp.screen.copy') }}" data-copied="{{ __('mcp.screen.copied') }}">
                    <pre x-ref="secret" class="overflow-x-auto whitespace-pre-wrap break-all rounded-md bg-surface-alt p-3 font-mono text-xs">{{ $url }}</pre>
                    <button type="button" x-on:click="copy" x-text="label" class="btn btn-secondary mt-2">{{ __('mcp.screen.copy') }}</button>
                    <p class="sr-only" role="status" x-text="status"></p>
                </div>
            </details>

            @foreach (['claude_code' => $claudeCode, 'claude_desktop' => $desktopHeader, 'claude_desktop_fallback' => $claudeDesktop, 'other' => $other] as $client => $block)
                <details class="rounded-md border border-line p-4">
                    <summary class="cursor-pointer font-medium">{{ __("mcp.screen.client.{$client}.title") }}</summary>
                    <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm">
                        @foreach (__("mcp.screen.client.{$client}.steps") as $step)
                            <li>{{ $step }}</li>
                        @endforeach
                    </ol>
                    <div class="mt-3" x-data="credentialCopy" data-copy="{{ __('mcp.screen.copy') }}" data-copied="{{ __('mcp.screen.copied') }}">
                        <pre x-ref="secret" class="overflow-x-auto whitespace-pre-wrap break-all rounded-md bg-surface-alt p-3 font-mono text-xs">{{ $block }}</pre>
                        <button type="button" x-on:click="copy" x-text="label" class="btn btn-secondary mt-2">{{ __('mcp.screen.copy') }}</button>
                        <p class="sr-only" role="status" x-text="status"></p>
                    </div>
                </details>
            @endforeach
        </div>
    </section>

    <section class="card" aria-labelledby="examples-title">
        <div class="card-body flex flex-col gap-4">
            <div>
                <h2 id="examples-title" class="text-base font-semibold">{{ __('mcp.screen.examples_title') }}</h2>
                <p class="mt-1 text-sm text-ink-muted">{{ __('mcp.screen.examples_note') }}</p>
            </div>
            @forelse ($prompts as $group => $texts)
                <div>
                    <p class="field-label">{{ __("mcp.screen.examples_group.{$group}") }}</p>
                    <ul class="mt-1.5 list-disc space-y-1 pl-5 text-sm">
                        @foreach ($texts as $text)
                            <li>{{ $text }}</li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <p class="text-sm text-ink-muted">{{ __('mcp.screen.tokens_empty') }}</p>
            @endforelse
        </div>
    </section>

    <section class="card" aria-labelledby="create-title">
        <form method="POST" action="{{ route('settings.mcp.store') }}" class="card-body form-grid" novalidate>
            @csrf
            <h2 id="create-title" class="span-full text-base font-semibold">{{ __('mcp.screen.create_title') }}</h2>
            <x-form.input name="name" :label="__('mcp.screen.name')" :value="old('name')" required maxlength="80" autocomplete="off" :hint="__('mcp.screen.name_hint')" :disabled="! $features->mcp()" />
            <x-form.select name="lifetime_days" :label="__('mcp.screen.lifetime')" :options="$lifetimes" :value="old('lifetime_days', config('mcp.token_default_days'))" required :disabled="! $features->mcp()" />
            <div class="span-full">
                <label class="flex items-start gap-3 text-sm">
                    <input type="checkbox" name="allow_write" value="1" class="checkbox mt-0.5" @checked(old('allow_write')) @disabled(! $features->mcp())>
                    <span>
                        <span class="font-medium">{{ __('mcp.screen.allow_write') }}</span>
                        <span class="field-hint block">{{ __('mcp.screen.allow_write_hint') }}</span>
                    </span>
                </label>
            </div>
            <div class="span-full flex justify-end">
                <button type="submit" class="btn btn-primary" @disabled(! $features->mcp())>{{ __('mcp.screen.create') }}</button>
            </div>
        </form>
    </section>

    <section class="card" aria-labelledby="tokens-title">
        <div class="card-body flex flex-col gap-4">
            <h2 id="tokens-title" class="text-base font-semibold">{{ __('mcp.screen.tokens_title') }}</h2>
            @if ($tokens->isEmpty())
                <p class="text-sm text-ink-muted">{{ __('mcp.screen.tokens_empty') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('mcp.screen.col_name') }}</th>
                                <th scope="col">{{ __('mcp.screen.col_prefix') }}</th>
                                <th scope="col">{{ __('mcp.screen.col_expires') }}</th>
                                <th scope="col">{{ __('mcp.screen.col_last_used') }}</th>
                                <th scope="col">{{ __('mcp.screen.col_ability') }}</th>
                                <th scope="col">{{ __('mcp.screen.col_status') }}</th>
                                <th scope="col"><span class="sr-only">{{ __('mcp.screen.col_actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tokens as $token)
                                <tr>
                                    <td>{{ $token->name }}</td>
                                    <td class="font-mono text-xs">{{ $token->prefix }}…</td>
                                    <td>{{ $token->expires_at->setTimezone(config('ehda.default_timezone'))->format(__('app.formats.date')) }}</td>
                                    <td>{{ $token->last_used_at?->setTimezone(config('ehda.default_timezone'))->format(__('app.formats.date')) ?? __('mcp.screen.never') }}</td>
                                    <td>{{ __('mcp.screen.ability.'.$token->ability) }}</td>
                                    <td>
                                        @if ($token->revoked_at)
                                            {{ __('mcp.screen.status_revoked') }}
                                        @elseif ($token->expires_at->isPast())
                                            {{ __('mcp.screen.status_expired') }}
                                        @else
                                            {{ __('mcp.screen.status_active') }}
                                        @endif
                                    </td>
                                    <td>
                                        @if ($token->revoked_at === null && ! $token->expires_at->isPast())
                                            <form method="POST" action="{{ route('settings.mcp.revoke', $token) }}" x-data="confirmSubmit" data-confirm="{{ __('mcp.screen.revoke_confirm') }}" @submit="ask">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-secondary">{{ __('mcp.screen.revoke') }}</button>
                                                @include('components.confirm-dialog')
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
</x-layouts.app>

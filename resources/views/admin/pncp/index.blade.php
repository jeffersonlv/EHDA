<x-layouts.admin :title="__('public_notices.admin_status.title')">
    <x-page-header help="admin_pncp" :title="__('public_notices.admin_status.title')" :subtitle="__('public_notices.admin_status.subtitle')" />

    @php
        $tz = 'America/Sao_Paulo';
        $fmt = fn ($date) => $date ? $date->copy()->setTimezone($tz)->format('d/m/Y H:i') : '—';
        $num = fn ($value) => number_format($value, 0, ',', '.');
        $runTone = fn (?string $status) => match ($status) {
            'ok' => 'success',
            'error' => 'danger',
            'running' => 'warning',
            default => 'neutral',
        };
        $spaceTone = $space['stop'] ? 'danger' : ($space['alert'] ? 'warning' : 'success');
    @endphp

    {{-- Situação geral: coleta ligada, última execução concluída, trava e espaço em disco. --}}
    <section class="card mt-6" aria-labelledby="pncp-state-title">
        <div class="card-header">
            <h2 id="pncp-state-title" class="section-title">{{ __('public_notices.admin_status.state') }}</h2>
            <span class="badge {{ $enabled ? 'badge-success' : 'badge-neutral' }}" data-collection-state>
                {{ $enabled ? __('public_notices.admin_status.on') : __('public_notices.admin_status.off') }}
            </span>
        </div>

        <div class="card-body grid grid-cols-1 gap-5 md:grid-cols-3">
            <dl class="flex flex-col gap-1">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('public_notices.admin_status.last_success') }}</dt>
                <dd class="font-display text-lg font-semibold tabular-nums text-ink">{{ $fmt($lastRun?->finished_at) }}</dd>
            </dl>
            <dl class="flex flex-col gap-1">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('public_notices.admin_status.lock') }}</dt>
                <dd class="text-base font-semibold text-ink">
                    @if ($lock)
                        <span class="badge badge-warning">{{ __('public_notices.admin_status.locked_until', ['time' => $fmt(\Illuminate\Support\Carbon::parse($lock->expires_at))]) }}</span>
                    @else
                        <span class="badge badge-success">{{ __('public_notices.admin_status.unlocked') }}</span>
                    @endif
                </dd>
            </dl>
            <div class="flex flex-col gap-2">
                <div class="flex items-baseline justify-between gap-3">
                    <span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('public_notices.admin_status.space_label') }}</span>
                    <span class="badge badge-{{ $spaceTone }}">{{ $space['percent'] }}%</span>
                </div>
                <progress class="h-2 w-full overflow-hidden rounded-full" max="100" value="{{ min(100, $space['percent']) }}" aria-label="{{ __('public_notices.admin_status.space_label') }}">{{ $space['percent'] }}%</progress>
                <p class="text-sm text-ink-soft">
                    {{ __('public_notices.admin_status.space', ['used' => number_format($space['used'], 1, ',', '.'), 'limit' => number_format($space['limit'], 0, ',', '.'), 'percent' => $space['percent']]) }}
                </p>
                @if ($space['stop'])
                    <p class="text-sm font-semibold text-danger-fg" role="alert">{{ __('public_notices.admin_status.stop') }}</p>
                @elseif ($space['alert'])
                    <p class="text-sm font-semibold text-warning-fg" role="status">{{ __('public_notices.admin_status.alert', ['percent' => config('pncp.space_alert_percent')]) }}</p>
                @endif
            </div>
        </div>
    </section>

    {{-- Números do acervo, em blocos: o que existe, o que mudou nas últimas 24 h e o que falta coletar. --}}
    <section class="card mt-6" aria-labelledby="pncp-counts-title">
        <div class="card-header">
            <h2 id="pncp-counts-title" class="section-title">{{ __('public_notices.admin_status.counts') }}</h2>
        </div>
        <div class="card-body grid grid-cols-2 gap-x-6 gap-y-6 lg:grid-cols-4">
            <dl class="flex flex-col gap-1">
                <dt class="text-sm font-medium text-ink-soft">{{ __('public_notices.admin_status.total') }}</dt>
                <dd class="font-display text-3xl font-bold leading-none tabular-nums text-ink">{{ $num($counts['notices']) }}</dd>
            </dl>
            <dl class="flex flex-col gap-1">
                <dt class="text-sm font-medium text-ink-soft">{{ __('public_notices.admin_status.open') }}</dt>
                <dd class="font-display text-3xl font-bold leading-none tabular-nums text-success-fg">{{ $num($counts['open']) }}</dd>
            </dl>
            <dl class="flex flex-col gap-1">
                <dt class="text-sm font-medium text-ink-soft">{{ __('public_notices.admin_status.items') }}</dt>
                <dd class="font-display text-3xl font-bold leading-none tabular-nums text-ink">{{ $num($counts['items']) }}</dd>
            </dl>
            <dl class="flex flex-col gap-1">
                <dt class="text-sm font-medium text-ink-soft">{{ __('public_notices.admin_status.files') }}</dt>
                <dd class="font-display text-3xl font-bold leading-none tabular-nums text-ink">{{ $num($counts['files']) }}</dd>
            </dl>
        </div>
        <div class="grid grid-cols-2 gap-x-6 gap-y-4 border-t border-line-soft px-4 py-4 sm:px-5 lg:grid-cols-4">
            <dl class="flex flex-col gap-0.5">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('public_notices.admin_status.added_24h') }}</dt>
                <dd class="text-base font-semibold tabular-nums text-ink">{{ $num($counts['added_24h']) }}</dd>
            </dl>
            <dl class="flex flex-col gap-0.5">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('public_notices.admin_status.updated_24h') }}</dt>
                <dd class="text-base font-semibold tabular-nums text-ink">{{ $num($counts['updated_24h']) }}</dd>
            </dl>
            <dl class="flex flex-col gap-0.5">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('public_notices.admin_status.items_pending') }}</dt>
                <dd class="text-base font-semibold tabular-nums {{ $counts['items_pending'] > 0 ? 'text-warning-fg' : 'text-ink' }}">{{ $num($counts['items_pending']) }}</dd>
            </dl>
            <dl class="flex flex-col gap-0.5">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('public_notices.admin_status.files_pending') }}</dt>
                <dd class="text-base font-semibold tabular-nums {{ $counts['files_pending'] > 0 ? 'text-warning-fg' : 'text-ink' }}">{{ $num($counts['files_pending']) }}</dd>
            </dl>
        </div>
    </section>

    <section class="card mt-6" aria-labelledby="pncp-cursors-title">
        <div class="card-header">
            <h2 id="pncp-cursors-title" class="section-title">{{ __('public_notices.admin_status.cursors') }}</h2>
        </div>
        <table class="rtable">
            <thead>
                <tr>
                    <th scope="col">{{ __('public_notices.admin_status.col_key') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_period') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_page') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_success') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_retry') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_error') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cursors as $cursor)
                    <tr>
                        <td data-label="{{ __('public_notices.admin_status.col_key') }}" class="font-mono text-xs">{{ $cursor->key }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_period') }}" class="tabular-nums">{{ $cursor->period_from?->format('d/m/Y') ?? '—' }} a {{ $cursor->period_to?->format('d/m/Y') ?? '—' }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_page') }}" class="tabular-nums">{{ $cursor->page }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_success') }}" class="tabular-nums">{{ $fmt($cursor->last_success_at) }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_retry') }}" class="tabular-nums">{{ $fmt($cursor->retry_at) }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_error') }}" class="{{ $cursor->last_error ? 'text-danger-fg' : 'text-ink-muted' }}">{{ $cursor->last_error ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ink-muted">{{ __('public_notices.admin_status.no_cursors') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="card mt-6" aria-labelledby="pncp-runs-title">
        <div class="card-header">
            <h2 id="pncp-runs-title" class="section-title">{{ __('public_notices.admin_status.runs') }}</h2>
        </div>
        <table class="rtable rtable-wide">
            <thead>
                <tr>
                    <th scope="col">{{ __('public_notices.admin_status.col_started') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_kind') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_status') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_calls') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_stored') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_changed') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_errors') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_429') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_message') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($runs as $run)
                    <tr>
                        <td data-label="{{ __('public_notices.admin_status.col_started') }}" class="tabular-nums">{{ $fmt($run->started_at) }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_kind') }}">{{ $run->kind }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_status') }}"><span class="badge badge-{{ $runTone($run->status) }}">{{ $run->status }}</span></td>
                        <td data-label="{{ __('public_notices.admin_status.col_calls') }}" class="text-right tabular-nums">{{ $run->calls }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_stored') }}" class="text-right tabular-nums">{{ $run->stored }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_changed') }}" class="text-right tabular-nums">{{ $run->changed }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_errors') }}" class="text-right tabular-nums {{ $run->errors > 0 ? 'font-semibold text-danger-fg' : '' }}">{{ $run->errors }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_429') }}" class="text-right tabular-nums {{ $run->rate_limited > 0 ? 'font-semibold text-warning-fg' : '' }}">{{ $run->rate_limited }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_message') }}" class="text-ink-soft">{{ $run->message ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-ink-muted">{{ __('public_notices.admin_status.no_runs') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="card mt-6 mb-6" aria-labelledby="pncp-recent-title">
        <div class="card-header">
            <h2 id="pncp-recent-title" class="section-title">{{ __('public_notices.admin_status.recent') }}</h2>
        </div>
        <table class="rtable rtable-wide">
            <thead>
                <tr>
                    <th scope="col">{{ __('public_notices.admin_status.col_notice') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_org') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_close') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_items') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_files') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_pncp_updated') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recent as $notice)
                    <tr>
                        <td data-label="{{ __('public_notices.admin_status.col_notice') }}" class="font-medium">{{ \Illuminate\Support\Str::limit($notice->object, 120) }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_org') }}" class="text-ink-soft">{{ $notice->org_name }} · {{ $notice->uf }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_close') }}" class="tabular-nums">{{ $fmt($notice->proposals_close_at) }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_items') }}" class="text-right tabular-nums">{{ $notice->items_collected_at ? $notice->items_count : __('public_notices.admin_status.pending') }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_files') }}" class="text-right tabular-nums">{{ $notice->files_collected_at ? $notice->files_count : __('public_notices.admin_status.pending') }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_pncp_updated') }}" class="tabular-nums">{{ $fmt($notice->pncp_updated_at) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-ink-muted">{{ __('public_notices.admin_status.no_notices') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    {{-- Relatos de demora: quando o usuário passou de 30 s esperando os itens e clicou em "Reportar". --}}
    <section class="card mt-6" aria-labelledby="pncp-delays-title">
        <div class="card-header">
            <h2 id="pncp-delays-title" class="section-title">{{ __('public_notices.admin_status.delays') }}</h2>
        </div>
        <p class="card-body pb-0 text-sm text-ink-soft">{{ __('public_notices.admin_status.delays_hint') }}</p>
        <table class="rtable rtable-wide">
            <thead>
                <tr>
                    <th scope="col">{{ __('public_notices.admin_status.col_reported') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_notice') }}</th>
                    <th scope="col">{{ __('public_notices.admin_status.col_queued') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_waited') }}</th>
                    <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_attempts') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($delays as $delay)
                    <tr>
                        <td data-label="{{ __('public_notices.admin_status.col_reported') }}" class="tabular-nums">{{ $fmt($delay->reported_at) }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_notice') }}" class="font-medium">
                            @if ($delay->notice)
                                {{ \Illuminate\Support\Str::limit($delay->notice->object, 120) }}
                                <span class="block text-xs text-ink-soft">{{ $delay->notice->org_name }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td data-label="{{ __('public_notices.admin_status.col_queued') }}" class="tabular-nums">{{ $fmt($delay->queued_at) }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_waited') }}" class="text-right tabular-nums">{{ gmdate($delay->elapsed_seconds >= 3600 ? 'H:i:s' : 'i:s', $delay->elapsed_seconds) }}</td>
                        <td data-label="{{ __('public_notices.admin_status.col_attempts') }}" class="text-right tabular-nums">{{ $delay->attempts }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-ink-muted">{{ __('public_notices.admin_status.no_delays') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.admin>

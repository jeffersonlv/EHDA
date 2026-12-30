<x-layouts.admin :title="__('public_notices.admin_status.title')">
    <x-page-header :title="__('public_notices.admin_status.title')" :subtitle="__('public_notices.admin_status.subtitle')" />

    @php($tz = 'America/Sao_Paulo')
    @php($fmt = fn ($date) => $date ? $date->copy()->setTimezone($tz)->format('d/m/Y H:i') : '—')

    <section class="card card-body mb-4" aria-labelledby="pncp-state-title">
        <h2 id="pncp-state-title" class="section-title">{{ __('public_notices.admin_status.state') }}</h2>
        <dl class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-3">
            <div>
                <dt class="text-sm">{{ __('public_notices.admin_status.collection') }}</dt>
                <dd class="font-semibold">{{ $enabled ? __('public_notices.admin_status.on') : __('public_notices.admin_status.off') }}</dd>
            </div>
            <div>
                <dt class="text-sm">{{ __('public_notices.admin_status.last_success') }}</dt>
                <dd class="font-semibold">{{ $fmt($lastRun?->finished_at) }}</dd>
            </div>
            <div>
                <dt class="text-sm">{{ __('public_notices.admin_status.lock') }}</dt>
                <dd class="font-semibold">{{ $lock ? __('public_notices.admin_status.locked_until', ['time' => $fmt(\Illuminate\Support\Carbon::parse($lock->expires_at))]) : __('public_notices.admin_status.unlocked') }}</dd>
            </div>
        </dl>

        <div class="mt-4">
            <p class="text-sm">
                {{ __('public_notices.admin_status.space', ['used' => number_format($space['used'], 1, ',', '.'), 'limit' => number_format($space['limit'], 0, ',', '.'), 'percent' => $space['percent']]) }}
            </p>
            <progress class="w-full mt-2" max="100" value="{{ min(100, $space['percent']) }}" aria-label="{{ __('public_notices.admin_status.space_label') }}">{{ $space['percent'] }}%</progress>
            @if ($space['stop'])
                <p class="text-sm mt-2 font-semibold" role="alert">{{ __('public_notices.admin_status.stop') }}</p>
            @elseif ($space['alert'])
                <p class="text-sm mt-2 font-semibold" role="status">{{ __('public_notices.admin_status.alert', ['percent' => config('pncp.space_alert_percent')]) }}</p>
            @endif
        </div>
    </section>

    <section class="card card-body mb-4" aria-labelledby="pncp-counts-title">
        <h2 id="pncp-counts-title" class="section-title">{{ __('public_notices.admin_status.counts') }}</h2>
        <dl class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-3">
            <div><dt class="text-sm">{{ __('public_notices.admin_status.total') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ number_format($counts['notices'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.open') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ number_format($counts['open'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.items') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ number_format($counts['items'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.files') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ number_format($counts['files'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.added_24h') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($counts['added_24h'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.updated_24h') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($counts['updated_24h'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.items_pending') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($counts['items_pending'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.files_pending') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($counts['files_pending'], 0, ',', '.') }}</dd></div>
        </dl>
    </section>

    <section class="card card-body mb-4" aria-labelledby="pncp-cursors-title">
        <h2 id="pncp-cursors-title" class="section-title">{{ __('public_notices.admin_status.cursors') }}</h2>
        <div class="overflow-x-auto mt-3">
            <table class="rtable rtable-wide w-full">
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
                            <td data-label="{{ __('public_notices.admin_status.col_key') }}" class="cell-main font-semibold break-words">{{ $cursor->key }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_period') }}" class="whitespace-nowrap tabular-nums">{{ $cursor->period_from?->format('d/m/Y') ?? '—' }} a {{ $cursor->period_to?->format('d/m/Y') ?? '—' }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_page') }}" class="tabular-nums">{{ $cursor->page }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_success') }}" class="whitespace-nowrap tabular-nums">{{ $fmt($cursor->last_success_at) }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_retry') }}" class="whitespace-nowrap tabular-nums">{{ $fmt($cursor->retry_at) }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_error') }}" class="max-w-md break-words">
                                @if ($cursor->last_error)
                                    <span class="text-danger-fg">{{ $cursor->last_error }}</span>
                                @else
                                    <span class="text-ink-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-ink-muted">{{ __('public_notices.admin_status.no_cursors') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card card-body mb-4" aria-labelledby="pncp-runs-title">
        <h2 id="pncp-runs-title" class="section-title">{{ __('public_notices.admin_status.runs') }}</h2>
        <div class="overflow-x-auto mt-3">
            <table class="rtable rtable-wide rtable-tight w-full">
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
                        @php($runStatus = match ($run->status) {
                            'running' => __('public_notices.admin_status.run_running'),
                            'ok' => __('public_notices.admin_status.run_ok'),
                            'error' => __('public_notices.admin_status.run_error'),
                            'skipped' => __('public_notices.admin_status.run_skipped'),
                            default => __('public_notices.admin_status.run_other'),
                        })
                        <tr>
                            <td data-label="{{ __('public_notices.admin_status.col_started') }}" class="cell-main whitespace-nowrap tabular-nums">{{ $fmt($run->started_at) }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_kind') }}" class="whitespace-nowrap">{{ $run->kind }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_status') }}">
                                <span @class([
                                    'badge justify-self-start',
                                    'badge-success' => $run->status === 'ok',
                                    'badge-warning' => $run->status === 'running' || $run->status === 'skipped',
                                    'badge-danger' => $run->status === 'error',
                                    'badge-neutral' => ! in_array($run->status, ['ok', 'running', 'skipped', 'error'], true),
                                ])>{{ $runStatus }}</span>
                            </td>
                            <td data-label="{{ __('public_notices.admin_status.col_calls') }}" class="text-right tabular-nums">{{ $run->calls }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_stored') }}" class="text-right tabular-nums">{{ $run->stored }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_changed') }}" class="text-right tabular-nums">{{ $run->changed }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_errors') }}" class="text-right tabular-nums">{{ $run->errors }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_429') }}" class="text-right tabular-nums">{{ $run->rate_limited }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_message') }}" class="max-w-md break-words text-ink-soft">{{ $run->message ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-ink-muted">{{ __('public_notices.admin_status.no_runs') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card card-body" aria-labelledby="pncp-recent-title">
        <h2 id="pncp-recent-title" class="section-title">{{ __('public_notices.admin_status.recent') }}</h2>
        <div class="overflow-x-auto mt-3">
            <table class="rtable rtable-wide rtable-tight w-full">
                <thead>
                    <tr>
                        <th scope="col">{{ __('public_notices.admin_status.col_notice') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_close') }}</th>
                        <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_items') }}</th>
                        <th scope="col" class="text-right">{{ __('public_notices.admin_status.col_files') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_pncp_updated') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $notice)
                        <tr>
                            <td data-label="{{ __('public_notices.admin_status.col_notice') }}" class="cell-wide">
                                <span class="flex flex-col gap-0.5">
                                    <span class="font-semibold break-words">{{ \Illuminate\Support\Str::limit($notice->object, 120) }}</span>
                                    <span class="text-xs text-ink-muted break-words">{{ $notice->org_name }} · {{ $notice->uf }}</span>
                                </span>
                            </td>
                            <td data-label="{{ __('public_notices.admin_status.col_close') }}" class="whitespace-nowrap tabular-nums">{{ $fmt($notice->proposals_close_at) }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_items') }}" class="text-right tabular-nums whitespace-nowrap">{{ $notice->items_collected_at ? $notice->items_count : __('public_notices.admin_status.pending') }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_files') }}" class="text-right tabular-nums whitespace-nowrap">{{ $notice->files_collected_at ? $notice->files_count : __('public_notices.admin_status.pending') }}</td>
                            <td data-label="{{ __('public_notices.admin_status.col_pncp_updated') }}" class="whitespace-nowrap tabular-nums">{{ $fmt($notice->pncp_updated_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-ink-muted">{{ __('public_notices.admin_status.no_notices') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.admin>

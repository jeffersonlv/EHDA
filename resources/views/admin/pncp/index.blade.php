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
            <div class="h-2 rounded bg-[var(--code)] mt-2" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $space['percent']) }}" aria-label="{{ __('public_notices.admin_status.space_label') }}">
                <div class="h-2 rounded {{ $space['stop'] ? 'bg-red-600' : ($space['alert'] ? 'bg-yellow-500' : 'bg-green-600') }}" style="width: {{ min(100, $space['percent']) }}%"></div>
            </div>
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
            <div><dt class="text-sm">{{ __('public_notices.admin_status.total') }}</dt><dd class="text-xl font-semibold">{{ number_format($counts['notices'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.open') }}</dt><dd class="text-xl font-semibold">{{ number_format($counts['open'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.items') }}</dt><dd class="text-xl font-semibold">{{ number_format($counts['items'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.files') }}</dt><dd class="text-xl font-semibold">{{ number_format($counts['files'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.added_24h') }}</dt><dd class="font-semibold">{{ number_format($counts['added_24h'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.updated_24h') }}</dt><dd class="font-semibold">{{ number_format($counts['updated_24h'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.items_pending') }}</dt><dd class="font-semibold">{{ number_format($counts['items_pending'], 0, ',', '.') }}</dd></div>
            <div><dt class="text-sm">{{ __('public_notices.admin_status.files_pending') }}</dt><dd class="font-semibold">{{ number_format($counts['files_pending'], 0, ',', '.') }}</dd></div>
        </dl>
    </section>

    <section class="card card-body mb-4" aria-labelledby="pncp-cursors-title">
        <h2 id="pncp-cursors-title" class="section-title">{{ __('public_notices.admin_status.cursors') }}</h2>
        <div class="overflow-x-auto mt-3">
            <table class="table w-full text-sm">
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
                            <td>{{ $cursor->key }}</td>
                            <td>{{ $cursor->period_from?->format('d/m/Y') ?? '—' }} a {{ $cursor->period_to?->format('d/m/Y') ?? '—' }}</td>
                            <td>{{ $cursor->page }}</td>
                            <td>{{ $fmt($cursor->last_success_at) }}</td>
                            <td>{{ $fmt($cursor->retry_at) }}</td>
                            <td class="break-words">{{ $cursor->last_error ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">{{ __('public_notices.admin_status.no_cursors') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card card-body mb-4" aria-labelledby="pncp-runs-title">
        <h2 id="pncp-runs-title" class="section-title">{{ __('public_notices.admin_status.runs') }}</h2>
        <div class="overflow-x-auto mt-3">
            <table class="table w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col">{{ __('public_notices.admin_status.col_started') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_kind') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_status') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_calls') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_stored') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_changed') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_errors') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_429') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_message') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($runs as $run)
                        <tr>
                            <td>{{ $fmt($run->started_at) }}</td>
                            <td>{{ $run->kind }}</td>
                            <td>{{ $run->status }}</td>
                            <td>{{ $run->calls }}</td>
                            <td>{{ $run->stored }}</td>
                            <td>{{ $run->changed }}</td>
                            <td>{{ $run->errors }}</td>
                            <td>{{ $run->rate_limited }}</td>
                            <td class="break-words">{{ $run->message ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9">{{ __('public_notices.admin_status.no_runs') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card card-body" aria-labelledby="pncp-recent-title">
        <h2 id="pncp-recent-title" class="section-title">{{ __('public_notices.admin_status.recent') }}</h2>
        <div class="overflow-x-auto mt-3">
            <table class="table w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col">{{ __('public_notices.admin_status.col_notice') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_org') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_close') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_items') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_files') }}</th>
                        <th scope="col">{{ __('public_notices.admin_status.col_pncp_updated') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $notice)
                        <tr>
                            <td class="break-words">{{ \Illuminate\Support\Str::limit($notice->object, 120) }}</td>
                            <td class="break-words">{{ $notice->org_name }} · {{ $notice->uf }}</td>
                            <td>{{ $fmt($notice->proposals_close_at) }}</td>
                            <td>{{ $notice->items_collected_at ? $notice->items->count() : __('public_notices.admin_status.pending') }}</td>
                            <td>{{ $notice->files_collected_at ? $notice->files()->count() : __('public_notices.admin_status.pending') }}</td>
                            <td>{{ $fmt($notice->pncp_updated_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">{{ __('public_notices.admin_status.no_notices') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.admin>

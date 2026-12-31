{{-- Alertas no sistema (M6a): mesmas fontes dos cartões, do mais urgente ao menos urgente. Sem e-mail. --}}
@props(['alerts'])
<section class="card" aria-labelledby="attention-title">
    <div class="card-header">
        <div>
            <h2 id="attention-title" class="section-title">{{ __('dashboard.attention.title') }}</h2>
            <p class="text-sm text-ink-muted">{{ __('dashboard.attention.hint') }}</p>
        </div>
    </div>
    @if ($alerts === [])
        <x-empty-state :title="__('dashboard.attention.empty')" />
    @else
        <table class="rtable">
            <thead>
                <tr>
                    <th scope="col">{{ __('dashboard.attention.columns.item') }}</th>
                    <th scope="col">{{ __('dashboard.attention.columns.detail') }}</th>
                    <th scope="col">{{ __('dashboard.attention.columns.tag') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($alerts as $alert)
                    <tr data-alert="{{ $alert['kind'] }}">
                        <td data-label="{{ __('dashboard.attention.columns.item') }}" class="font-medium"><a href="{{ $alert['href'] }}" class="link link-touch">{{ $alert['title'] }}</a></td>
                        <td data-label="{{ __('dashboard.attention.columns.detail') }}" class="text-ink-soft">{{ $alert['detail'] }}</td>
                        <td data-label="{{ __('dashboard.attention.columns.tag') }}"><span class="badge badge-{{ $alert['tone'] }}">{{ $alert['tag'] }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="border-t border-line-soft px-4 py-2 sm:px-5">
            <a href="{{ route('notifications.index') }}" class="link link-touch">{{ __('app.ux.notifications') }}<span class="sr-only"> {{ __('dashboard.attention.title') }}</span></a>
        </div>
    @endif
</section>

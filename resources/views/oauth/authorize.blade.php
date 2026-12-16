<x-layouts.app :title="__('oauth.title')">
    <x-page-header help="oauth_authorize" :title="__('oauth.title')" :subtitle="__('oauth.subtitle', ['client' => $client->name])" />

    <section class="card" aria-labelledby="consent-title">
        <div class="card-body flex flex-col gap-4">
            <h2 id="consent-title" class="text-base font-semibold">{{ __('oauth.consent_title', ['client' => $client->name]) }}</h2>

            <dl class="grid gap-2 text-sm sm:grid-cols-[max-content_1fr] sm:gap-x-4">
                <dt class="font-medium">{{ __('oauth.company') }}</dt>
                <dd>{{ $company->name }}</dd>
                <dt class="font-medium">{{ __('oauth.redirect_host') }}</dt>
                <dd class="break-all">{{ $redirectHost }}</dd>
                <dt class="font-medium">{{ __('oauth.access') }}</dt>
                <dd>{{ __('oauth.access_read') }}</dd>
            </dl>

            @unless ($canIssue)
                <p class="alert alert-warn" role="note">{{ __('oauth.no_plan') }}</p>
            @endunless

            <form method="POST" action="{{ route('oauth.authorize.approve') }}" class="flex flex-col gap-4" data-native>
                @csrf
                <input type="hidden" name="client_id" value="{{ $client->client_id }}">
                <input type="hidden" name="redirect_uri" value="{{ $params['redirect_uri'] }}">
                <input type="hidden" name="code_challenge" value="{{ $params['code_challenge'] }}">
                <input type="hidden" name="code_challenge_method" value="S256">
                <input type="hidden" name="response_type" value="code">
                <input type="hidden" name="resource" value="{{ $params['resource'] }}">
                <input type="hidden" name="scope" value="{{ implode(' ', $params['scopes']) }}">
                @if ($params['state'] !== null)
                    <input type="hidden" name="state" value="{{ $params['state'] }}">
                @endif

                @if ($writeRequested)
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="allow_write" value="1" class="mt-1">
                        <span>{{ __('oauth.allow_write') }}</span>
                    </label>
                @endif

                <div class="flex flex-wrap gap-3">
                    <button type="submit" name="decision" value="approve" class="btn btn-primary" @disabled(! $canIssue)>{{ __('oauth.approve') }}</button>
                    <button type="submit" name="decision" value="deny" class="btn btn-secondary">{{ __('oauth.deny') }}</button>
                </div>
            </form>

            <p class="text-xs text-muted">{{ __('oauth.revoke_hint') }}</p>
        </div>
    </section>
</x-layouts.app>

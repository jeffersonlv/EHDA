<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Enums\PermissionAction;
use App\Models\Company;
use App\Models\Pncp\PublicNotice;
use App\Models\Pncp\PublicNoticeItemDelayReport;
use App\Models\PublicNoticeFavorite;
use App\Models\User;
use App\Services\Addons\ModuleActivation;
use App\Services\Permissions\PermissionResolver;
use App\Services\Pncp\PncpSpaceGuard;
use App\Services\Pncp\PncpSyncRunner;
use App\Services\PublicNotices\PublicNoticeItemComparison;
use App\Services\PublicNotices\PublicNoticeSearch;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Licitações abertas do PNCP (ADR-0023, fase 1). Desativado => 404; ativo sem "Ver" => 403.
 * Só lê o banco local. A importação fica em outra rota e exige "Criar" em Editais.
 */
class PublicNoticeController extends Controller
{
    private const STALE_AFTER_HOURS = 6;

    public function __construct(
        private readonly ModuleActivation $activation,
        private readonly PermissionResolver $permissions,
        private readonly PublicNoticeSearch $search,
        private readonly PncpSpaceGuard $space,
    ) {}

    public function index(Request $request): View
    {
        $company = $this->ensureAccess($request);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'uf' => ['nullable', 'array', 'max:27'],
            'uf.*' => ['string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'modality' => ['nullable', 'array', 'max:5'],
            'modality.*' => ['integer', 'in:'.implode(',', config('pncp.modalidades'))],
            'min_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'max_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'include_unknown' => ['nullable', 'boolean'],
            'origin' => ['nullable', 'array', 'max:2'],
            'origin.*' => ['string', 'in:pncp,ehda'],
            'closes_from' => ['nullable', 'date_format:Y-m-d'],
            'closes_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:closes_from'],
        ]);

        $tz = $company->timezone();
        $now = CarbonImmutable::now();
        $notices = $this->search->search($filters, $now, $tz);
        $words = PublicNoticeSearch::words($filters['q'] ?? null);
        $matched = $this->search->matchedItems(collect($notices->items()), $words);
        $lastUpdate = $this->search->lastUpdatedAt();

        return view('public-notices.index', [
            'notices' => $notices,
            'filters' => $filters,
            'matched' => $matched,
            'tz' => $tz,
            'lastUpdate' => $lastUpdate,
            'stale' => $lastUpdate === null || $lastUpdate->lt($now->subHours(self::STALE_AFTER_HOURS)),
            'modalities' => config('pncp.modalidades'),
            'canImport' => $this->canImport($request),
            'favorites' => $this->favoriteUuids($request),
        ]);
    }

    public function show(Request $request, string $notice): View
    {
        $company = $this->ensureAccess($request);

        $record = PublicNotice::query()->where('uuid', $notice)->firstOrFail();

        return view('public-notices.show', [
            'notice' => $record->load(['items' => fn ($q) => $q->orderBy('number'), 'files']),
            'tz' => $company->timezone(),
            'canImport' => $this->canImport($request),
            'collectionStopped' => $this->space->stopsCollection(),
            'favorite' => PublicNoticeFavorite::query()->with('users:id')->where('public_notice_uuid', $record->uuid)->first(),
            'audience' => User::query()->where('company_id', $company->getKey())->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Fragmento da seção de itens. A tela o busca de tempos em tempos enquanto a coleta está na fila.
     */
    public function items(Request $request, string $notice): View
    {
        $this->ensureAccess($request);

        return $this->itemsView($this->noticeWithItems($notice));
    }

    /**
     * Busca os itens da licitação já (ADR-0024). Se a API não responder, põe na fila do coletor (cron).
     * Com JavaScript, devolve só o fragmento (sem recarregar a página); sem JavaScript, volta para a licitação.
     */
    public function requestItems(Request $request, string $notice, PncpSyncRunner $collector): View|RedirectResponse
    {
        $this->ensureAccess($request);

        $record = PublicNotice::query()->where('uuid', $notice)->firstOrFail();

        // Licitação encerrada não entra na coleta (o cron só pega propostas abertas): não enfileira.
        // Pedido novo zera a espera de uma tentativa anterior que falhou, e a fila fica como plano B.
        if ($record->items_collected_at === null && $record->proposals_close_at->isFuture()) {
            $record->forceFill([
                'items_for_update_at' => $record->items_for_update_at ?? now(),
                'items_attempts' => 0,
                'items_retry_at' => null,
            ])->save();

            // ADR-0024: busca já, em uma única execução. Se não der, a licitação segue na fila para o cron.
            $collector->collectNow($record);
            $record->refresh();
        }

        if ($request->header('X-Partial') === '1') {
            return $this->itemsView($this->noticeWithItems($notice));
        }

        // Sem JavaScript, volta para a licitação mantendo os filtros da busca.
        return redirect()->route('public-notices.show', ['notice' => $record->uuid] + $request->query());
    }

    /**
     * ADR-0025: lê o edital e os itens do PNCP agora e mostra o que mudou. Não grava nada.
     */
    public function compare(Request $request, string $notice, PncpSyncRunner $collector, PublicNoticeItemComparison $comparison): View
    {
        $this->ensureAccess($request);

        $record = PublicNotice::query()->where('uuid', $notice)->with(['items' => fn ($q) => $q->orderBy('number')])->firstOrFail();
        $live = $collector->liveSnapshot($record, CarbonImmutable::now()->addSeconds(25));

        $diff = null;

        if ($live !== null) {
            $items = $comparison->compare($record->items, $live['items']);
            $noticeChanges = $comparison->compareNotice($record, $live['notice']);

            $diff = [
                'items' => $items,
                'notice' => $noticeChanges,
                'upToDate' => $items['upToDate'] && $noticeChanges === [],
            ];
        }

        return view('public-notices.compare', [
            'notice' => $record,
            'diff' => $diff,
        ]);
    }

    /**
     * ADR-0025: atualiza o edital e os itens no banco local com os do PNCP, pelo mesmo coletor do "Buscar itens agora".
     */
    public function updateItems(Request $request, string $notice, PncpSyncRunner $collector): RedirectResponse
    {
        $this->ensureAccess($request);

        $record = PublicNotice::query()->where('uuid', $notice)->firstOrFail();
        $result = $collector->refreshNow($record);

        $target = route('public-notices.items.compare', $record->uuid);

        return $result === 'collected'
            ? redirect($target)->with('status', __('public_notices.compare.updated'))
            : redirect($target)->with('error', __('public_notices.compare.update_error'));
    }

    /**
     * Relato do botão "Reportar" (aparece após 20 s na fila). Guarda só o tempo decorrido, para o admin ver a demora.
     */
    public function reportItemsDelay(Request $request, string $notice): Response
    {
        $this->ensureAccess($request);

        $record = PublicNotice::query()->where('uuid', $notice)->firstOrFail();
        $data = $request->validate([
            'elapsed_seconds' => ['required', 'integer', 'min:0', 'max:604800'],
        ]);

        PublicNoticeItemDelayReport::query()->create([
            'public_notice_id' => $record->id,
            'elapsed_seconds' => $data['elapsed_seconds'],
            'queued_at' => $record->items_for_update_at,
            'attempts' => $record->items_attempts,
            'reported_at' => now(),
        ]);

        return response()->noContent();
    }

    /**
     * Meus favoritos: licitações que a empresa marcou e que este usuário pode ver, do encerramento mais próximo.
     */
    public function favorites(Request $request): View
    {
        $company = $this->ensureAccess($request);

        $filters = $request->validate([
            'status' => ['nullable', 'string', 'in:open,closed'],
        ]);

        $now = CarbonImmutable::now();

        $query = PublicNotice::query()
            ->whereIn('uuid', $this->favoriteUuids($request));

        if (($filters['status'] ?? null) === 'open') {
            $query->where('proposals_close_at', '>', $now->utc());
        } elseif (($filters['status'] ?? null) === 'closed') {
            $query->where('proposals_close_at', '<=', $now->utc());
        }

        $notices = $query->orderBy('proposals_close_at')->orderBy('id')->get();

        return view('public-notices.favorites', [
            'notices' => $notices,
            'filters' => $filters,
            'tz' => $company->timezone(),
            'now' => $now,
        ]);
    }

    /**
     * Favorita a licitação para a empresa. "audience" (opcional) são os usuários que veem; vazio = a empresa toda.
     * Sem "audience_set" no pedido, os destinatários atuais ficam como estão.
     */
    public function favorite(Request $request, string $notice): View|RedirectResponse
    {
        $company = $this->ensureAccess($request);

        $record = PublicNotice::query()->where('uuid', $notice)->firstOrFail();

        $data = $request->validate([
            'scope' => ['nullable', 'string', 'in:all,me'],
            'audience_set' => ['nullable', 'boolean'],
            'audience' => ['nullable', 'array', 'max:200'],
            'audience.*' => ['integer', Rule::exists('users', 'id')->where('company_id', $company->getKey())],
        ]);

        $scope = $data['scope'] ?? null;

        // Nenhum nome marcado = ninguém vê: a licitação sai dos favoritos (não vira "toda a empresa").
        if ($scope === null && $request->boolean('audience_set')) {
            $chosen = collect($data['audience'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();

            if ($chosen->isEmpty()) {
                PublicNoticeFavorite::query()->where('public_notice_uuid', $record->uuid)->delete();

                return $this->favoriteAnswer($request, $record, __('public_notices.favorites.removed'));
            }

            $companyUsers = User::query()->where('company_id', $company->getKey())->count();
            // Marcar todo mundo equivale a "toda a empresa": assim entram também os próximos usuários.
            $audience = $chosen->count() >= $companyUsers ? [] : $chosen->all();
        } else {
            $audience = null;
        }

        $favorite = PublicNoticeFavorite::query()->firstOrNew(['public_notice_uuid' => $record->uuid]);

        if (! $favorite->exists) {
            $favorite->created_by = $request->user()->id;
            $favorite->save();
        }

        // Atalhos do painel: a empresa toda (sem destinatários) ou só quem clicou.
        if ($scope === 'all') {
            $favorite->users()->sync([]);
        } elseif ($scope === 'me') {
            $favorite->users()->sync([$request->user()->id]);
        } elseif ($audience !== null) {
            $favorite->users()->sync($audience);
        }

        return $this->favoriteAnswer($request, $record, __('public_notices.favorites.saved'));
    }

    /**
     * Tira a licitação dos favoritos da empresa. Se já não estiver lá, não faz nada.
     */
    public function unfavorite(Request $request, string $notice): View|RedirectResponse
    {
        $this->ensureAccess($request);

        $record = PublicNotice::query()->where('uuid', $notice)->firstOrFail();

        PublicNoticeFavorite::query()->where('public_notice_uuid', $record->uuid)->delete();

        return $this->favoriteAnswer($request, $record, __('public_notices.favorites.removed'));
    }

    /**
     * Com JavaScript (X-Partial), devolve só o trecho que mudou: o painel ou o coração. Sem JavaScript, volta para a tela.
     */
    private function favoriteAnswer(Request $request, PublicNotice $record, string $message): View|RedirectResponse
    {
        if ($request->header('X-Partial') !== '1') {
            return back()->with('status', $message);
        }

        if ($request->input('region') === 'heart') {
            return view('public-notices._favorite-heart', [
                'uuid' => $record->uuid,
                'favorite' => PublicNoticeFavorite::query()->where('public_notice_uuid', $record->uuid)->exists(),
            ]);
        }

        $company = $request->user()->company;

        return view('public-notices._favorite-panel', [
            'notice' => $record,
            'favorite' => PublicNoticeFavorite::query()->with('users:id')->where('public_notice_uuid', $record->uuid)->first(),
            'audience' => User::query()->where('company_id', $company->getKey())->orderBy('name')->get(['id', 'name']),
            'message' => $message,
        ]);
    }

    /** @return list<string> uuids das licitações favoritadas que este usuário pode ver */
    private function favoriteUuids(Request $request): array
    {
        return PublicNoticeFavorite::query()
            ->visibleTo($request->user())
            ->pluck('public_notice_uuid')
            ->all();
    }

    private function itemsView(PublicNotice $notice): View
    {
        return view('public-notices.items', [
            'notice' => $notice,
            'collectionStopped' => $this->space->stopsCollection(),
        ]);
    }

    private function noticeWithItems(string $notice): PublicNotice
    {
        return PublicNotice::query()
            ->where('uuid', $notice)
            ->with(['items' => fn ($q) => $q->orderBy('number')])
            ->firstOrFail();
    }

    private function ensureAccess(Request $request): Company
    {
        $user = $request->user();
        $company = $user->company;

        abort_unless($company !== null && $this->activation->isActive($company, 'public_notices'), 404);
        abort_unless($this->permissions->allows($user, Module::PublicNotices), 403);

        return $company;
    }

    private function canImport(Request $request): bool
    {
        return $this->permissions->allows($request->user(), Module::Tenders, PermissionAction::Create);
    }
}

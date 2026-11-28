<?php

namespace App\Http\Controllers;

use App\Http\Requests\Lists\PublicBodyIndexRequest;
use App\Http\Requests\PublicBodies\PublicBodyRequest;
use App\Models\PublicBody;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Support\CsvExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Órgãos públicos (M1). Rota com can: + authorize() aqui: 404 entre empresas antes de 403.
 */
class PublicBodyController extends Controller
{
    public function index(PublicBodyIndexRequest $request): View
    {
        $this->authorize('viewAny', PublicBody::class);

        $filters = $request->filters();

        return view('public-bodies.index', [
            // M2: colunas Editais e Último edital (sessão mais recente, exibida no fuso da empresa).
            'publicBodies' => PublicBody::query()->filter($filters)->withCount('tenders')->withMax('tenders', 'session_at')
                ->orderBy('name')->orderBy('uasg')->paginate(20)->withQueryString(),
            'filters' => $filters,
            'timezone' => $request->user()->company->timezone(),
        ]);
    }

    public function export(PublicBodyIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', PublicBody::class);

        $filters = $request->filters();
        $query = PublicBody::query()->filter($filters)->orderBy('name')->orderBy('uasg');

        $audit->log('public_bodies.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count()]);

        return CsvExporter::download(
            'orgaos-publicos-'.now()->format('Y-m-d').'.csv',
            [__('public_bodies.fields.name'), __('public_bodies.fields.buying_unit'), __('public_bodies.fields.uasg')],
            $query,
            fn (PublicBody $body) => [$body->name, $body->buying_unit, $body->uasg],
        );
    }

    public function create(): View
    {
        $this->authorize('create', PublicBody::class);

        return view('public-bodies.form', ['publicBody' => new PublicBody, 'canSave' => true]);
    }

    public function store(PublicBodyRequest $request): RedirectResponse
    {
        $this->authorize('create', PublicBody::class);

        PublicBody::query()->create($request->validated());

        return redirect()->route('public-bodies.index')->with('status', __('public_bodies.flash.created'));
    }

    public function edit(PublicBody $publicBody): View
    {
        $this->authorize('view', $publicBody);

        return view('public-bodies.form', [
            'publicBody' => $publicBody,
            'canSave' => request()->user()->can('update', $publicBody),
        ]);
    }

    public function update(PublicBodyRequest $request, PublicBody $publicBody): RedirectResponse
    {
        $this->authorize('update', $publicBody);

        $publicBody->update($request->validated());

        return redirect()->route('public-bodies.index')->with('status', __('public_bodies.flash.updated'));
    }

    public function destroy(PublicBody $publicBody, DeletionGuard $guard): RedirectResponse
    {
        $this->authorize('delete', $publicBody);

        $guard->delete($publicBody);

        return redirect()->route('public-bodies.index')->with('status', __('public_bodies.flash.deleted'));
    }
}

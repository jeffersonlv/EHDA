<?php

namespace App\Http\Controllers;

use App\Http\Requests\Lists\PublicBodyIndexRequest;
use App\Http\Requests\PublicBodies\PublicBodyRequest;
use App\Models\PublicBody;
use App\Services\AuditLogger;
use App\Services\DeletionGuard;
use App\Services\Trash\TrashService;
use App\Support\CsvExporter;
use App\Support\Undo;
use Illuminate\Http\JsonResponse;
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
        // M2: colunas Editais (contagem) e Último edital (sessão mais recente, no fuso da empresa).
        // Regra do M1 (SEC1-01): a data do último edital é dado de Editais — só com "Ver" lá.
        $canSeeTenders = $request->user()->can('tenders.view');
        $query = PublicBody::query()->filter($filters);

        // REV2-01: a contagem de editais também é dado de Editais; sem "Ver" lá nem é consultada.
        if ($canSeeTenders) {
            $query->withCount('tenders')->withMax('tenders', 'session_at');
        }

        return view('public-bodies.index', [
            'publicBodies' => $query->orderBy('name')->paginate(20)->withQueryString(),
            'canSeeTenders' => $canSeeTenders,
            'filters' => $filters,
            'timezone' => $request->user()->company->timezone(),
        ]);
    }

    public function export(PublicBodyIndexRequest $request, AuditLogger $audit): StreamedResponse
    {
        $this->authorize('export', PublicBody::class);

        $filters = $request->filters();
        $query = PublicBody::query()->filter($filters)->orderBy('name');

        $audit->log('public_bodies.exported', null, ['filters' => $filters, 'rows' => (clone $query)->count()]);

        return CsvExporter::download(
            'orgaos-publicos-'.now()->format('Y-m-d').'.csv',
            [__('public_bodies.fields.name')],
            $query,
            fn (PublicBody $body) => [$body->name],
        );
    }

    public function create(): View
    {
        $this->authorize('create', PublicBody::class);

        return view('public-bodies.form', ['publicBody' => new PublicBody, 'canSave' => true]);
    }

    public function store(PublicBodyRequest $request, TrashService $trash): RedirectResponse|JsonResponse
    {
        $this->authorize('create', PublicBody::class);

        $trash->purgeTwins(PublicBody::class, 'name', $request->validated('name'));
        $trash->purgeTwins(PublicBody::class, 'uasg', $request->validated('uasg'));

        $publicBody = $this->createOrFail(fn () => PublicBody::query()->create($request->validated()));

        // A01: cadastro rápido dentro do formulário do edital (mesma rota, mesma validação e auditoria).
        if ($request->expectsJson()) {
            return response()->json(['uuid' => $publicBody->uuid, 'name' => $publicBody->name], 201);
        }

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

    public function update(PublicBodyRequest $request, PublicBody $publicBody, TrashService $trash): RedirectResponse
    {
        $this->authorize('update', $publicBody);

        $trash->purgeTwins(PublicBody::class, 'name', $request->validated('name'), $publicBody->getKey());
        $trash->purgeTwins(PublicBody::class, 'uasg', $request->validated('uasg'), $publicBody->getKey());

        $publicBody->update($request->validated());

        return redirect()->route('public-bodies.index')->with('status', __('public_bodies.flash.updated'));
    }

    public function destroy(PublicBody $publicBody, DeletionGuard $guard): RedirectResponse
    {
        $this->authorize('delete', $publicBody);

        $name = $publicBody->name;
        $guard->delete($publicBody);

        return redirect()->route('public-bodies.index')->with('undo', Undo::flash(route('public-bodies.restore', $publicBody), __('app.trash.deleted', ['name' => $name])));
    }

    public function restore(PublicBody $publicBody, TrashService $trash): RedirectResponse
    {
        $this->authorize('delete', $publicBody);

        if ($error = $trash->restore($publicBody)) {
            return back()->with('error', __($error));
        }

        return redirect()->route('public-bodies.index')->with('status', __('app.trash.restored', ['name' => $publicBody->name]));
    }
}
